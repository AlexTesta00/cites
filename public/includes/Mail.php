<?php

declare(strict_types=1);

/*
 * Posta: come si compone un'email, quella con il codice di accesso e un piccolo client SMTP, senza librerie esterne.
 */

final class MailException extends RuntimeException
{
}

/** Le stesse parti diventano testo semplice e HTML. Niente link: gli indirizzi si leggono e basta. */
final class Letter
{
    /**
     * @param list<string|array<string,string>> $parts paragrafi (con "# " davanti sono titoli) ed elenchi "voce => valore"
     * @return array{subject:string,text:string,html:string}
     */
    public static function compose(string $subject, string $lang, array $parts): array
    {
        $text = [];
        $html = '';
        foreach ($parts as $part) {
            if (is_array($part)) {
                $text[] = implode("\n", array_map(static fn (string $label, string $value): string => "$label: $value", array_keys($part), $part));
                $rows = array_map(static fn (string $label, string $value): string => '<strong>' . e($label) . ':</strong> ' . e($value), array_keys($part), $part);
                $html .= '<p style="margin:0 0 20px;padding:16px 18px;border-radius:14px;background:#fff;font-size:14px;line-height:1.7">' . implode('<br>', $rows) . '</p>';
            } elseif (str_starts_with($part, '# ')) {
                $text[] = mb_strtoupper(substr($part, 2));
                $html .= '<p style="margin:24px 0 6px;font-size:14px;line-height:1.4;font-weight:700">' . e(substr($part, 2)) . '</p>';
            } else {
                $text[] = $part;
                $html .= '<p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#33322e">' . e($part) . '</p>';
            }
        }
        $site = (string) parse_url(CITES_SITE_URL, PHP_URL_HOST);
        return ['subject' => $subject, 'text' => implode("\n\n", $text) . "\n\nCites\n$site\n", 'html' => self::page($lang, $html)];
    }

    /** La cornice comune: il marchio in alto e il sito in fondo. */
    public static function page(string $lang, string $inner): string
    {
        return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Cites</title></head>'
            . '<body style="margin:0;padding:0;background:#f2f0ea;font-family:Montserrat,\'Segoe UI\',Helvetica,Arial,sans-serif;color:#0b0b0c">'
            . '<div style="max-width:440px;margin:0 auto;padding:40px 24px">'
            . '<p style="margin:0 0 32px;font-size:26px;font-weight:800;letter-spacing:-1px">Cites<span style="color:#2e62ff">.</span></p>'
            . $inner
            . '<p style="margin:32px 0 0;font-size:12px;color:#77756e">' . parse_url(CITES_SITE_URL, PHP_URL_HOST) . '</p>'
            . '</div></body></html>';
    }
}

/** Il messaggio con il codice. Senza link: non servono, e ai filtri antispam danno un motivo in meno. */
final class LoginMail
{
    /** @return array{subject:string,text:string,html:string} */
    public static function compose(string $code, string $lang, int $minutes): array
    {
        $words = $lang === 'en' ? [
            'subject' => '{code} is your Cites code',
            'intro' => 'Here is your code to sign in to Cites:',
            'expires' => 'It expires in {minutes} minutes. Never share it: nobody from Cites will ask you for it.',
            'why' => 'You’re getting this because someone asked to sign in to Cites with this address. Wasn’t you? Ignore this email: without the code nobody can get in.',
        ] : [
            'subject' => '{code} è il tuo codice per Cites',
            'intro' => 'Ecco il tuo codice per entrare in Cites:',
            'expires' => 'Scade tra {minutes} minuti. Non darlo a nessuno: da Cites non te lo chiederemo mai.',
            'why' => 'Ti scriviamo perché qualcuno ha chiesto di entrare in Cites con questo indirizzo. Non sei tu? Ignora questa email: senza il codice non entra nessuno.',
        ];
        $fill = static fn (string $text): string => strtr($text, ['{code}' => $code, '{minutes}' => (string) $minutes]);
        ['intro' => $intro, 'expires' => $expires, 'why' => $why] = array_map($fill, $words);
        $site = parse_url(CITES_SITE_URL, PHP_URL_HOST);
        $text = "$intro\n\n$code\n\n$expires\n\n$why\n\nCites\n$site\n";
        $html = '<p style="margin:0 0 16px;font-size:16px;line-height:1.5">' . e($intro) . '</p>'
            . '<p style="margin:0 0 24px;padding:18px 0;border-radius:14px;background:#0b0b0c;color:#f2f0ea;text-align:center;font-size:34px;font-weight:700;letter-spacing:10px;text-indent:10px">' . $code . '</p>'
            . '<p style="margin:0 0 12px;font-size:14px;line-height:1.55;color:#4a4943">' . e($expires) . '</p>'
            . '<p style="margin:0;font-size:14px;line-height:1.55;color:#4a4943">' . e($why) . '</p>';
        return ['subject' => $fill($words['subject']), 'text' => $text, 'html' => Letter::page($lang, $html)];
    }
}

/** Spedisce con la casella indicata nelle impostazioni. */
final class Mailer
{
    private const TIMEOUT = 12;

    /**
     * @param array{transport:string,host:string,port:int,secure:string,user:string,password:string,from:string,name:string} $mail
     * @param string $dir cartella privata, usata solo dalle prove in locale
     */
    public function __construct(private readonly array $mail, private readonly string $dir)
    {
    }

    /** Falso se mancano la casella o la sua password: inutile allora creare un codice. */
    public function isReady(): bool
    {
        return match ($this->mail['transport']) {
            'file' => true,
            'smtp' => $this->mail['host'] !== '' && $this->mail['from'] !== '' && ($this->mail['user'] === '' || $this->mail['password'] !== ''),
            default => false,
        };
    }

    /** @param array{subject:string,text:string,html:string} $message */
    public function send(string $to, array $message): void
    {
        if (!$this->isReady()) {
            throw new MailException('Posta non configurata.');
        }
        if ($this->mail['transport'] === 'file') {
            $this->write($to, $message);
            return;
        }
        $this->deliver($to, $this->build($to, $message));
    }

    /**
     * Messaggio completo, testo e HTML, con le righe chiuse da CRLF.
     *
     * @param array{subject:string,text:string,html:string} $message
     */
    public function build(string $to, array $message): string
    {
        foreach ([$to, $this->mail['from'], $this->mail['name']] as $value) {
            if (preg_match('/[\r\n]/', $value) === 1) {
                throw new MailException('Indirizzo non valido.');
            }
        }
        $boundary = 'cites-' . bin2hex(random_bytes(12));
        $domain = substr((string) strrchr($this->mail['from'], '@'), 1);
        $lines = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . self::encode($this->mail['name']) . ' <' . $this->mail['from'] . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encode($message['subject']),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'Auto-Submitted: auto-generated',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            '',
        ];
        foreach (['text/plain' => $message['text'], 'text/html' => $message['html']] as $type => $content) {
            array_push(
                $lines,
                '--' . $boundary,
                'Content-Type: ' . $type . '; charset=utf-8',
                'Content-Transfer-Encoding: quoted-printable',
                '',
                quoted_printable_encode((string) preg_replace('/\r\n|\r|\n/', "\r\n", $content)),
            );
        }
        $lines[] = '--' . $boundary . '--';
        return implode("\r\n", $lines) . "\r\n";
    }

    private static function encode(string $text): string
    {
        return preg_match('/^[\x20-\x7e]*$/D', $text) === 1 ? $text : '=?UTF-8?B?' . base64_encode($text) . '?=';
    }

    private function deliver(string $to, string $data): void
    {
        $secure = $this->mail['secure'] !== 'none';
        $address = ($secure ? 'ssl://' : 'tcp://') . $this->mail['host'] . ':' . $this->mail['port'];
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->mail['host'], 'SNI_enabled' => true]]);
        $socket = @stream_socket_client($address, $number, $reason, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new MailException('Connessione alla casella non riuscita: ' . ($reason !== '' ? $reason : 'nessuna risposta'));
        }
        stream_set_timeout($socket, self::TIMEOUT);
        try {
            self::expect($socket, null, [220]);
            self::expect($socket, 'EHLO ' . (parse_url(CITES_SITE_URL, PHP_URL_HOST) ?: 'localhost'), [250]);
            if ($this->mail['user'] !== '') {
                self::expect($socket, 'AUTH PLAIN ' . base64_encode("\0" . $this->mail['user'] . "\0" . $this->mail['password']), [235], 'AUTH');
            }
            self::expect($socket, 'MAIL FROM:<' . $this->mail['from'] . '>', [250]);
            self::expect($socket, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT');
            self::expect($socket, 'DATA', [354]);
            // Una riga che comincia con un punto ne riceve un altro: il punto da solo chiude il messaggio.
            self::expect($socket, preg_replace('/^\./m', '..', $data) . '.', [250], 'messaggio');
            @fwrite($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
    }

    /**
     * Manda un comando e controlla la risposta.
     *
     * @param resource $socket
     * @param list<int> $codes
     * @param string|null $label nome da scrivere nell'errore al posto del comando, che può contenere dati privati
     */
    private static function expect($socket, ?string $command, array $codes, ?string $label = null): void
    {
        if ($command !== null) {
            $rest = $command . "\r\n";
            while ($rest !== '') {
                $written = @fwrite($socket, $rest);
                if ($written === false || $written === 0) {
                    throw new MailException('La casella ha chiuso la connessione.');
                }
                $rest = substr($rest, $written);
            }
        }
        do {
            $line = fgets($socket, 1024);
            if ($line === false) {
                throw new MailException('La casella non ha risposto (' . ($label ?? $command ?? 'saluto') . ').');
            }
        } while (isset($line[3]) && $line[3] === '-'); // risposta su più righe: conta l'ultima
        if (!in_array((int) $line, $codes, true)) {
            throw new MailException('Risposta inattesa (' . ($label ?? $command ?? 'saluto') . '): ' . trim((string) preg_replace('/\S+@\S+/', '…', $line)));
        }
    }

    /** @param array{subject:string,text:string} $message */
    private function write(string $to, array $message): void
    {
        $dir = $this->dir . '/posta';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new MailException('Cartella delle prove non disponibile.');
        }
        $text = "A: $to\nOggetto: {$message['subject']}\n\n{$message['text']}";
        file_put_contents($dir . '/ultima.txt', $text);
        file_put_contents($dir . '/tutte.txt', $text . str_repeat('-', 60) . "\n", FILE_APPEND);
    }
}
