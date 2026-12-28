<?php

declare(strict_types=1);

/*
 * Account di Cites: email confermate con un codice, sessioni e Pro.
 *
 * Un solo file SQLite nella cartella privata (vedi Settings.php). Di una persona si salvano l'email, le date di
 * iscrizione e di ultimo accesso e, se ce l'ha, da dove arriva il Pro. Niente password. Codici e sessioni sono salvati
 * solo come impronta: chi leggesse il file non potrebbe usarli per entrare. Per i limiti agli invii l'indirizzo IP
 * diventa un'impronta con una chiave casuale, cancellata il giorno dopo.
 */
final class Accounts
{
    /** Largo apposta: un'email può arrivare in ritardo, e chi la trova nello spam ci mette un po'. */
    public const CODE_MINUTES = 30;
    /** Tentativi per ogni codice: poi ne serve uno nuovo. */
    public const MAX_ATTEMPTS = 5;
    /** Secondi da aspettare prima di chiedere un altro codice. */
    public const RESEND_SECONDS = 45;
    /** Codici al giorno per la stessa email. */
    public const DAILY_PER_EMAIL = 8;
    public const SESSION_DAYS = 180;

    private const DAY = 86400;

    private readonly PDO $db;

    /** @param string $file percorso del file SQLite, oppure ":memory:" nei test */
    public function __construct(string $file)
    {
        if ($file !== ':memory:') {
            $dir = dirname($file);
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new RuntimeException('Cartella degli account non disponibile.');
            }
        }
        $isNew = $file !== ':memory:' && !is_file($file);
        $this->db = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5, // secondi di attesa se un'altra richiesta sta scrivendo
        ]);
        if ($isNew) {
            @chmod($file, 0600);
        }
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->prepareTables();
    }

    /** Email in minuscolo e controllata; null se non è valida. */
    public static function normalizeEmail(string $email): ?string
    {
        $email = trim($email);
        $at = strrpos($email, '@');
        if ($at === false || strlen($email) > 254) {
            return null;
        }
        $domain = substr($email, $at + 1);
        if (preg_match('/[^\x20-\x7e]/', $domain) === 1) {
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            $domain = is_string($ascii) ? $ascii : $domain;
        }
        $email = strtolower(substr($email, 0, $at) . '@' . $domain);
        // Solo caratteri normali: l'indirizzo finisce anche nelle intestazioni dell'email.
        return preg_match('/^[a-z0-9.!#$%&\'*+\/=?^_`{|}~-]{1,64}@([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/D', $email) === 1
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /* ---------- Codici ---------- */

    /**
     * Crea un codice nuovo, se i limiti lo permettono. Quello di prima smette di valere.
     *
     * @param string $network rete di chi lo chiede (indirizzo IPv4 o /64 IPv6)
     * @param int $dailyMax email che la casella può mandare in un giorno
     * @return array{status:'ok',code:string}|array{status:'wait',seconds:int}|array{status:'too_many'|'full'}
     */
    public function newCode(string $email, string $network, int $dailyMax, int $now): array
    {
        return $this->transaction(function () use ($email, $network, $dailyMax, $now): array {
            $this->forgetOld($now);
            $last = $this->value('SELECT sent_at FROM codes WHERE email = ?', [$email]);
            if ($last !== null && $now - (int) $last < self::RESEND_SECONDS) {
                return ['status' => 'wait', 'seconds' => self::RESEND_SECONDS - ($now - (int) $last)];
            }
            $day = gmdate('Y-m-d', $now);
            $from = 'net:' . hash_hmac('sha256', $network, $this->dayKey($day));
            // Una rete può essere di tante persone (gli operatori telefonici condividono gli indirizzi): limite largo,
            // ma nessuno da solo può finire le email di tutti.
            if ($this->sent($day, 'mail:' . $email) >= self::DAILY_PER_EMAIL || $this->sent($day, $from) >= max(20, intdiv($dailyMax, 4))) {
                return ['status' => 'too_many'];
            }
            if ($this->sent($day, 'all') >= $dailyMax) {
                return ['status' => 'full'];
            }
            foreach (['all', 'mail:' . $email, $from] as $key) {
                $this->run('INSERT INTO sends (day, name, n) VALUES (?, ?, 1) ON CONFLICT (day, name) DO UPDATE SET n = n + 1', [$day, $key]);
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $salt = bin2hex(random_bytes(16));
            $this->run(
                'INSERT OR REPLACE INTO codes (email, salt, hash, sent_at, expires_at, attempts) VALUES (?, ?, ?, ?, ?, 0)',
                [$email, $salt, hash_hmac('sha256', $code, $salt . $email), $now, $now + self::CODE_MINUTES * 60],
            );
            return ['status' => 'ok', 'code' => $code];
        });
    }

    /** L'email non è partita: il codice non vale e l'invio non conta. */
    public function cancelCode(string $email, string $network, int $now): void
    {
        $this->transaction(function () use ($email, $network, $now): void {
            $day = gmdate('Y-m-d', $now);
            $this->run('DELETE FROM codes WHERE email = ?', [$email]);
            foreach (['all', 'mail:' . $email, 'net:' . hash_hmac('sha256', $network, $this->dayKey($day))] as $key) {
                $this->run('UPDATE sends SET n = n - 1 WHERE day = ? AND name = ? AND n > 0', [$day, $key]);
            }
        });
    }

    /**
     * Controlla il codice. Se è giusto l'email è confermata: la prima volta nasce l'account.
     *
     * @return array{status:'ok',user:array<string,mixed>}|array{status:'wrong',left:int}|array{status:'expired'}
     */
    public function checkCode(string $email, string $code, int $now): array
    {
        return $this->transaction(function () use ($email, $code, $now): array {
            $row = $this->row('SELECT * FROM codes WHERE email = ?', [$email]);
            if ($row === null || (int) $row['expires_at'] < $now || (int) $row['attempts'] >= self::MAX_ATTEMPTS) {
                return ['status' => 'expired'];
            }
            if (!hash_equals((string) $row['hash'], hash_hmac('sha256', $code, $row['salt'] . $email))) {
                $this->run('UPDATE codes SET attempts = attempts + 1 WHERE email = ?', [$email]);
                $left = self::MAX_ATTEMPTS - (int) $row['attempts'] - 1;
                return $left > 0 ? ['status' => 'wrong', 'left' => $left] : ['status' => 'expired'];
            }
            $this->run('DELETE FROM codes WHERE email = ?', [$email]);
            $this->run(
                'INSERT INTO users (email, joined_at, seen_at) VALUES (?, ?, ?)
                 ON CONFLICT (email) DO UPDATE SET joined_at = COALESCE(joined_at, excluded.joined_at), seen_at = excluded.seen_at',
                [$email, $now, $now],
            );
            return ['status' => 'ok', 'user' => $this->userByEmail($email)];
        });
    }

    /* ---------- Sessioni ---------- */

    /** Apre una sessione e restituisce il gettone da mettere nel cookie. */
    public function openSession(int $userId, int $now): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->run('INSERT INTO sessions (hash, user_id, seen_at, expires_at) VALUES (?, ?, ?, ?)', [hash('sha256', $token), $userId, $now, $now + self::SESSION_DAYS * self::DAY]);
        return $token;
    }

    /**
     * La persona a cui appartiene il gettone, null se la sessione è scaduta o non esiste.
     * "renewed" dice se la scadenza è stata spostata in avanti (al massimo una volta al giorno).
     *
     * @return array{user:array<string,mixed>,renewed:bool}|null
     */
    public function session(string $token, int $now): ?array
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) !== 1) {
            return null;
        }
        $hash = hash('sha256', $token);
        $session = $this->row('SELECT user_id, seen_at FROM sessions WHERE hash = ? AND expires_at > ?', [$hash, $now]);
        $user = $session === null ? null : $this->row('SELECT * FROM users WHERE id = ?', [$session['user_id']]);
        if ($session === null || $user === null) {
            return null;
        }
        $renewed = $now - (int) $session['seen_at'] > self::DAY;
        if ($renewed) {
            $this->run('UPDATE sessions SET seen_at = ?, expires_at = ? WHERE hash = ?', [$now, $now + self::SESSION_DAYS * self::DAY, $hash]);
            $this->run('UPDATE users SET seen_at = ? WHERE id = ?', [$now, $user['id']]);
        }
        return ['user' => $user, 'renewed' => $renewed];
    }

    public function closeSession(string $token): void
    {
        $this->run('DELETE FROM sessions WHERE hash = ?', [hash('sha256', $token)]);
    }

    /* ---------- Persone ---------- */

    /** @return array<string,mixed>|null */
    public function userByEmail(string $email): ?array
    {
        return $this->row('SELECT * FROM users WHERE email = ?', [$email]);
    }

    /** @return array<string,mixed>|null */
    public function userById(int $id): ?array
    {
        return $this->row('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** Cancella la persona, le sue sessioni e i codici in attesa. */
    public function deleteUser(int $id): void
    {
        $this->transaction(function () use ($id): void {
            $user = $this->userById($id);
            if ($user === null) {
                return;
            }
            $this->run('DELETE FROM codes WHERE email = ?', [$user['email']]);
            $this->run('DELETE FROM sends WHERE name = ?', ['mail:' . $user['email']]);
            $this->run('DELETE FROM users WHERE id = ?', [$id]);
        });
    }

    /* ---------- Pro ---------- */

    /**
     * Dà il Pro a un'email, anche se non è ancora mai entrata: lo troverà al primo accesso.
     *
     * @param 'gift'|'whop' $source regalato da chi gestisce il sito oppure comprato
     * @param string|null $payment codice del pagamento, per ritrovarlo in caso di rimborso
     */
    public function givePro(string $email, string $source, ?string $payment, int $now): void
    {
        $this->run(
            'INSERT INTO users (email, pro, pro_source, pro_at, payment) VALUES (?, 1, ?, ?, ?)
             ON CONFLICT (email) DO UPDATE SET pro = 1, pro_source = excluded.pro_source, pro_at = excluded.pro_at,
                 payment = COALESCE(excluded.payment, payment)',
            [$email, $source, $now, $payment],
        );
    }

    /** Toglie il Pro. Se quella persona non era mai entrata non resta niente di lei. */
    public function takePro(string $email): void
    {
        $this->run('UPDATE users SET pro = 0, pro_source = NULL, pro_at = NULL WHERE email = ?', [$email]);
        $this->run('DELETE FROM users WHERE email = ? AND joined_at IS NULL AND payment IS NULL', [$email]);
    }

    /** Rimborso o contestazione: il Pro comprato con quel pagamento finisce. Quello regalato resta. */
    public function takeProByPayment(string $payment): bool
    {
        return $this->run("UPDATE users SET pro = 0, pro_source = NULL, pro_at = NULL WHERE payment = ? AND pro = 1 AND pro_source = 'whop'", [$payment]) > 0;
    }

    /** Contestazione vinta: il Pro torna. */
    public function returnProByPayment(string $payment, int $now): bool
    {
        return $this->run("UPDATE users SET pro = 1, pro_source = 'whop', pro_at = ? WHERE payment = ? AND pro = 0", [$now, $payment]) > 0;
    }

    /** @return list<array<string,mixed>> chi ha il Pro, dal più recente */
    public function proUsers(): array
    {
        return $this->rows('SELECT * FROM users WHERE pro = 1 ORDER BY pro_at DESC, id DESC');
    }

    /** @return list<array<string,mixed>> ultimi iscritti senza Pro */
    public function latestFree(int $limit): array
    {
        return $this->rows('SELECT * FROM users WHERE pro = 0 AND joined_at IS NOT NULL ORDER BY joined_at DESC, id DESC LIMIT ' . max(1, $limit));
    }

    /** @return array{joined:int,pro:int,bought:int} */
    public function totals(): array
    {
        $row = $this->row("SELECT COUNT(joined_at) AS joined, COALESCE(SUM(pro), 0) AS pro, COALESCE(SUM(pro = 1 AND pro_source = 'whop'), 0) AS bought FROM users");
        return ['joined' => (int) ($row['joined'] ?? 0), 'pro' => (int) ($row['pro'] ?? 0), 'bought' => (int) ($row['bought'] ?? 0)];
    }

    /** Email mandate oggi: la casella ha un limite al giorno. */
    public function sentToday(int $now): int
    {
        return $this->sent(gmdate('Y-m-d', $now), 'all');
    }

    /**
     * Esegue il lavoro di un avviso una volta sola: chi li manda può ripetere lo stesso avviso più volte.
     * Se il lavoro fallisce l'avviso non risulta ricevuto, così il prossimo tentativo lo ripete.
     */
    public function once(string $id, int $now, callable $work): bool
    {
        return $this->transaction(function () use ($id, $now, $work): bool {
            if ($this->run('INSERT OR IGNORE INTO notices (id, at) VALUES (?, ?)', [$id, $now]) === 0) {
                return false;
            }
            $work();
            return true;
        });
    }

    /* ---------- Interni ---------- */

    private function prepareTables(): void
    {
        if ((int) $this->value('PRAGMA user_version') >= 1) {
            return;
        }
        $this->transaction(function (): void {
            $this->db->exec(
                // AUTOINCREMENT: il numero di chi si cancella non passa mai a un'altra persona.
                'CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    email TEXT NOT NULL UNIQUE,
                    joined_at INTEGER, -- primo accesso; vuoto se ha ricevuto il Pro prima di entrare
                    seen_at INTEGER,
                    pro INTEGER NOT NULL DEFAULT 0,
                    pro_source TEXT, -- gift o whop
                    pro_at INTEGER,
                    payment TEXT
                );
                CREATE INDEX IF NOT EXISTS users_payment ON users (payment);
                CREATE TABLE IF NOT EXISTS codes (
                    email TEXT PRIMARY KEY,
                    salt TEXT NOT NULL,
                    hash TEXT NOT NULL,
                    sent_at INTEGER NOT NULL,
                    expires_at INTEGER NOT NULL,
                    attempts INTEGER NOT NULL
                );
                CREATE TABLE IF NOT EXISTS sessions (
                    hash TEXT PRIMARY KEY,
                    user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
                    seen_at INTEGER NOT NULL,
                    expires_at INTEGER NOT NULL
                );
                CREATE INDEX IF NOT EXISTS sessions_user ON sessions (user_id);
                CREATE TABLE IF NOT EXISTS sends (day TEXT NOT NULL, name TEXT NOT NULL, n INTEGER NOT NULL, PRIMARY KEY (day, name));
                CREATE TABLE IF NOT EXISTS day_keys (day TEXT PRIMARY KEY, secret TEXT NOT NULL);
                CREATE TABLE IF NOT EXISTS notices (id TEXT PRIMARY KEY, at INTEGER NOT NULL);
                PRAGMA user_version = 1;',
            );
        });
    }

    /** Butta via codici e sessioni scaduti, i conteggi e le chiavi dei giorni passati, gli avvisi vecchi. */
    private function forgetOld(int $now): void
    {
        $day = gmdate('Y-m-d', $now);
        $this->run('DELETE FROM codes WHERE expires_at < ?', [$now]);
        $this->run('DELETE FROM sessions WHERE expires_at < ?', [$now]);
        $this->run('DELETE FROM sends WHERE day <> ?', [$day]);
        $this->run('DELETE FROM day_keys WHERE day <> ?', [$day]);
        $this->run('DELETE FROM notices WHERE at < ?', [$now - 60 * self::DAY]);
    }

    /** Chiave del giorno per le impronte degli indirizzi. */
    private function dayKey(string $day): string
    {
        $this->run('INSERT OR IGNORE INTO day_keys (day, secret) VALUES (?, ?)', [$day, bin2hex(random_bytes(32))]);
        return (string) $this->value('SELECT secret FROM day_keys WHERE day = ?', [$day]);
    }

    private function sent(string $day, string $name): int
    {
        return (int) $this->value('SELECT n FROM sends WHERE day = ? AND name = ?', [$day, $name]);
    }

    /** @param list<mixed> $values */
    private function run(string $sql, array $values = []): int
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement->rowCount();
    }

    /**
     * @param list<mixed> $values
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $values = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll();
    }

    /**
     * @param list<mixed> $values
     * @return array<string,mixed>|null
     */
    private function row(string $sql, array $values = []): ?array
    {
        return $this->rows($sql, $values)[0] ?? null;
    }

    /** @param list<mixed> $values */
    private function value(string $sql, array $values = []): mixed
    {
        $row = $this->row($sql, $values);
        return $row === null ? null : reset($row);
    }

    /**
     * Un'operazione per volta: IMMEDIATE prende subito il blocco in scrittura, quindi due richieste insieme non
     * possono provare lo stesso codice né superare i limiti.
     *
     * @template T
     * @param callable():T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->db->exec('COMMIT');
            return $result;
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK');
            throw $error;
        }
    }
}
