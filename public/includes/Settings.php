<?php

declare(strict_types=1);

/*
 * Impostazioni private: chi gestisce il sito, posta per i codici di accesso, acquisto con Whop.
 *
 * Stanno in config.ini, insieme all'archivio degli account, in una cartella fuori dal sito pubblicato: sul server è
 * cites-data, accanto a public_html; in locale è data/, ignorata da git. Così dal web non si leggono nemmeno se
 * sparisce il .htaccess, e non finiscono nel repository. Il modello da compilare è dev/config.example.ini.
 */
final class Settings
{
    /** @param list<string> $owners */
    private function __construct(
        public readonly string $dir,
        public readonly array $owners,
        /** @var array{transport:string,host:string,port:int,secure:string,user:string,password:string,from:string,name:string,daily_max:int} */
        public readonly array $mail,
        /** @var array{enabled:bool,sandbox:bool,seller:string,api_key:string,account_id:string,webhook_secret:string,launch_variant:string,full_variant:string} */
        public readonly array $whop,
    ) {
    }

    /** Impostazioni di questa installazione, lette una volta sola. */
    public static function current(): self
    {
        static $current = null;
        return $current ??= self::load(self::defaultDir());
    }

    public static function load(string $dir): self
    {
        $file = $dir . '/config.ini';
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        // Si compila a mano: un errore di battitura spegne la posta, non il sito. RAW: le password si leggono come scritte.
        $config = @parse_ini_string((string) preg_replace('/^\xEF\xBB\xBF/', '', $text), true, INI_SCANNER_RAW);
        return self::from(is_array($config) ? $config : [], $dir);
    }

    /** @param array<string,mixed> $config */
    public static function from(array $config, string $dir): self
    {
        $mail = is_array($config['mail'] ?? null) ? $config['mail'] : [];
        $whop = is_array($config['whop'] ?? null) ? $config['whop'] : [];
        $text = static function (array $from, string $key, string $default = ''): string {
            $value = is_scalar($from[$key] ?? null) ? trim((string) $from[$key]) : '';
            return $value !== '' ? $value : $default;
        };
        $isOn = static fn (string $key): bool => in_array(strtolower($text($whop, $key)), ['1', 'true', 'yes', 'on', 'si', 'sì'], true);
        $owners = array_filter(array_map(Accounts::normalizeEmail(...), preg_split('/[\s,;]+/', $text($config, 'owners')) ?: []));
        return new self(
            $dir,
            array_values(array_unique($owners)),
            [
                // Senza impostazioni la posta è spenta; in sviluppo (dev/router.php) i messaggi finiscono in un file.
                'transport' => $text($mail, 'transport', $mail !== [] ? 'smtp' : (getenv('CITES_DEV') === '1' ? 'file' : 'off')),
                'host' => $text($mail, 'host', 'smtp.hostinger.com'),
                'port' => (int) $text($mail, 'port', '465'),
                'secure' => $text($mail, 'secure', 'ssl'),
                'user' => $text($mail, 'user'),
                'password' => $text($mail, 'password'),
                'from' => $text($mail, 'from', $text($mail, 'user')),
                'name' => $text($mail, 'name', 'Cites'),
                'daily_max' => max(1, (int) $text($mail, 'daily_max', '90')),
            ],
            [
                'enabled' => $isOn('enabled'),
                'sandbox' => $isOn('sandbox'),
                'seller' => $text($whop, 'seller'),
                'api_key' => $text($whop, 'api_key'),
                'account_id' => $text($whop, 'account_id'),
                'webhook_secret' => $text($whop, 'webhook_secret'),
                'launch_variant' => $text($whop, 'launch_variant'),
                'full_variant' => $text($whop, 'full_variant'),
            ],
        );
    }

    public function isOwner(string $email): bool
    {
        return in_array(Accounts::mailbox($email), array_map(Accounts::mailbox(...), $this->owners), true);
    }

    /** L'acquisto si apre solo se è acceso e c'è tutto quello che serve: altrimenti il sito dice "in arrivo". */
    public function canSell(): bool
    {
        return $this->missingToSell() === [];
    }

    /** @return list<string> voci di config.ini ancora da compilare per aprire l'acquisto */
    public function missingToSell(): array
    {
        $empty = array_filter(['seller', 'api_key', 'webhook_secret', 'full_variant'], fn (string $key): bool => $this->whop[$key] === '');
        return [...array_values($empty), ...($this->whop['enabled'] ? [] : ['enabled'])];
    }

    /** Chi vende il Pro, con indirizzo e telefono: la legge vuole che si leggano prima di comprare. */
    public function seller(): string
    {
        return implode(', ', array_filter([CITES_AUTHOR, $this->whop['seller']]));
    }

    /**
     * Annota un problema in errori.log, nella cartella privata: il registro degli errori del server non si può leggere.
     * Gli indirizzi email vengono tolti.
     */
    public function report(string $problem): void
    {
        $file = $this->dir . '/errori.log';
        $line = gmdate('Y-m-d H:i:s') . ' ' . preg_replace(['/\S+@\S+/', '/\s+/'], ['…', ' '], $problem) . PHP_EOL;
        $isFull = is_file($file) && filesize($file) > 200_000;
        if (!is_dir($this->dir) || @file_put_contents($file, $line, ($isFull ? 0 : FILE_APPEND) | LOCK_EX) === false) {
            error_log('Cites: ' . $line);
        }
    }

    /** @return list<string> ultimi problemi annotati, dal più recente */
    public function problems(int $limit): array
    {
        $lines = @file($this->dir . '/errori.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return is_array($lines) ? array_reverse(array_slice($lines, -max(1, $limit))) : [];
    }

    private static function defaultDir(): string
    {
        $dir = getenv('CITES_DATA');
        // public_html/cites è il sito: due livelli sopra c'è la cartella del dominio, che il web non serve.
        return is_string($dir) && $dir !== '' ? $dir : dirname(CITES_PUBLIC, 2) . '/cites-data';
    }
}
