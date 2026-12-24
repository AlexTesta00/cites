<?php

declare(strict_types=1);

/*
 * Contatore anonimo delle citazioni create.
 * Nessun dato personale: si salvano solo due totali. Per frenare gli abusi
 * RateLimiter tiene, fino alla prima visita del giorno dopo, un'impronta HMAC dell'IP
 * con una chiave che cambia ogni giorno. La chiave del giorno nasce da un segreto
 * salvato in secret.php e non finisce mai in ratelimit.json: se la cartella
 * restasse senza protezione (.htaccess assente), dal web si leggerebbero solo
 * impronte inutilizzabili, perché un file PHP chiesto dal browser non mostra nulla.
 */

final class CounterStore
{
    public function __construct(private readonly string $dir)
    {
    }

    /** @return array{people:int,images:int} */
    public function read(): array
    {
        return $this->withLock(fn (): array => $this->load());
    }

    /** @return array{people:int,images:int} */
    public function add(int $people, int $images): array
    {
        return $this->withLock(function () use ($people, $images): array {
            $totals = $this->load();
            $totals['people'] += max(0, $people);
            $totals['images'] += max(0, $images);
            $this->save($totals);
            return $totals;
        });
    }

    /** @return array{people:int,images:int} */
    private function load(): array
    {
        $file = $this->dir . '/counter.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        return [
            'people' => max(0, (int) ($data['people'] ?? 0)),
            'images' => max(0, (int) ($data['images'] ?? 0)),
        ];
    }

    /** @param array{people:int,images:int} $totals */
    private function save(array $totals): void
    {
        $file = $this->dir . '/counter.json';
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode($totals + ['updated' => gmdate('c')]));
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Impossibile salvare il contatore.');
        }
    }

    /**
     * @template T
     * @param callable():T $work
     * @return T
     */
    private function withLock(callable $work): mixed
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Cartella dati non disponibile.');
        }
        $lock = fopen($this->dir . '/counter.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Impossibile bloccare il contatore.');
        }
        try {
            flock($lock, LOCK_EX);
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

final class RateLimiter
{
    private const MAX_ENTRIES = 20000;

    public function __construct(
        private readonly string $dir,
        private readonly int $minInterval = 2,
        private readonly int $dailyMax = 300,
    ) {
    }

    public function allow(string $ip, int $now): bool
    {
        $file = $this->dir . '/ratelimit.json';
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            return true;
        }
        try {
            flock($handle, LOCK_EX);
            $raw = stream_get_contents($handle);
            $state = $raw ? json_decode($raw, true) : null;
            $day = gmdate('Y-m-d', $now);
            // Un file del vecchio formato conteneva la chiave: si riparte da zero e la chiave sparisce.
            if (!is_array($state) || ($state['day'] ?? '') !== $day || array_key_exists('key', $state)
                || !is_array($state['hits'] ?? null)) {
                $state = ['day' => $day, 'hits' => []];
            }
            $key = hash_hmac('sha256', $day, $this->secret());
            $id = substr(hash_hmac('sha256', $ip, $key), 0, 24);
            [$count, $last] = $state['hits'][$id] ?? [0, 0];
            $allowed = $count < $this->dailyMax && ($now - (int) $last) >= $this->minInterval;
            if ($allowed) {
                $state['hits'][$id] = [$count + 1, $now];
                if (count($state['hits']) > self::MAX_ENTRIES) {
                    uasort($state['hits'], static fn (array $a, array $b): int => $b[1] <=> $a[1]);
                    $state['hits'] = array_slice($state['hits'], 0, intdiv(self::MAX_ENTRIES, 2), true);
                }
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) json_encode($state));
                fflush($handle);
            }
            return $allowed;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Cancella le impronte dei giorni passati. allow() riparte da zero solo quando qualcuno scarica: senza
     * questa chiamata, fatta a ogni visita (api/visits.php), le ultime resterebbero sul server fino ad allora.
     */
    public function forgetPastDays(int $now): void
    {
        $file = $this->dir . '/ratelimit.json';
        $today = gmdate('Y-m-d', $now);
        // Se il file è stato scritto oggi non c'è niente da cancellare: di solito ci si ferma qui, senza aprirlo.
        $written = is_file($file) ? filemtime($file) : false;
        if ($written === false || gmdate('Y-m-d', $written) === $today) {
            return;
        }
        $handle = fopen($file, 'r+');
        if ($handle === false) {
            return;
        }
        try {
            flock($handle, LOCK_EX);
            $state = json_decode((string) stream_get_contents($handle), true);
            // Mentre si aspettava il blocco può essere arrivato il primo download di oggi: quello resta.
            if (!is_array($state) || ($state['day'] ?? '') !== $today) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, (string) json_encode(['day' => $today, 'hits' => []]));
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Segreto del limitatore, creato alla prima richiesta. Si chiama solo con il
     * blocco su ratelimit.json già preso, quindi due richieste non lo creano insieme.
     */
    private function secret(): string
    {
        $file = $this->dir . '/secret.php';
        try {
            $secret = is_file($file) ? (include $file) : null;
        } catch (Throwable) {
            $secret = null;
        }
        if (is_string($secret) && preg_match('/^[0-9a-f]{64}$/', $secret) === 1) {
            return $secret;
        }
        $secret = bin2hex(random_bytes(32));
        $code = "<?php\n\n// Segreto del limitatore del contatore: resta sul server, non va copiato altrove.\n"
            . "return '" . $secret . "';\n";
        // Se non si riesce a salvarlo il contatore funziona lo stesso, solo senza limite tra una richiesta e l'altra.
        if (@file_put_contents($file, $code, LOCK_EX) !== false && function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        return $secret;
    }
}
