<?php

declare(strict_types=1);

/*
 * Statistiche anonime: quante persone visitano Cites, aprono l'editor, scaricano o condividono, e con quale template.
 * Stesso metodo di alextesta.space, che ogni sera legge questi totali per il suo report.
 *
 * - Un file al giorno (ora di Roma) con i soli totali. Finché il giorno è aperto contiene anche una chiave casuale
 *   e un codice anonimo per persona, che servono a contarla una volta sola. Il giorno dopo vengono cancellati:
 *   nessuno può più riconoscere la stessa persona da un giorno all'altro.
 * - Indirizzo IP e browser servono solo a calcolare il codice e non vengono mai scritti.
 * - La frase, l'autore e l'indirizzo della pagina non arrivano fin qui: il browser non li manda.
 * - Ogni file è un .php che si ferma alla prima riga: anche se sparisse il .htaccess, dal web risponde 404.
 *
 * Il report di alextesta.space legge questi file: la prima riga e i nomi delle chiavi vanno cambiati insieme a lui
 * (e in quel caso aumenta "v").
 */

/** Da dove arriva una visita. */
final class StatsSource
{
    public const ALL = ['instagram', 'facebook', 'google', 'search', 'assistants', 'whatsapp', 'tiktok', 'linkedin', 'site', 'direct', 'other'];

    /** Siti e app Android (che arrivano con il nome del pacchetto); valgono anche i sottodomini. */
    private const HOSTS = [
        // Gli assistenti AI vengono prima di Google, che altrimenti prenderebbe gemini.google.com.
        'assistants' => ['chatgpt.com', 'openai.com', 'perplexity.ai', 'gemini.google.com', 'bard.google.com', 'copilot.microsoft.com',
            'chat.deepseek.com', 'chat.mistral.ai', 'grok.com', 'meta.ai', 'you.com', 'phind.com', 'com.openai.chatgpt',
            'ai.perplexity.app.android', 'com.google.android.apps.bard', 'com.microsoft.copilot',
            'com.deepseek.chat', 'ai.mistral.chat', 'ai.x.grok'],
        'instagram' => ['instagram.com', 'ig.me', 'cdninstagram.com', 'com.instagram.android'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.me', 'messenger.com', 'facebook.net', 'com.facebook.katana', 'com.facebook.orca', 'com.facebook.lite'],
        'google' => ['googleadservices.com', 'googlesyndication.com', 'com.google.android.googlequicksearchbox'],
        'search' => ['bing.com', 'duckduckgo.com', 'ecosia.org', 'qwant.com', 'startpage.com', 'baidu.com', 'naver.com', 'seznam.cz', 'sogou.com',
            'so.com', 'ask.com', 'kagi.com', 'mojeek.com', 'presearch.com', 'ya.ru', 'search.brave.com', 'search.aol.com', 'search.libero.it'],
        'whatsapp' => ['whatsapp.com', 'whatsapp.net', 'wa.me', 'l.wl.co', 'com.whatsapp'],
        'tiktok' => ['tiktok.com', 'tiktokv.com', 'com.zhiliaoapp.musically', 'com.ss.android.ugc.trill'],
        'linkedin' => ['linkedin.com', 'lnkd.in', 'com.linkedin.android'],
        'site' => ['alextesta.space'],
    ];

    /** Siti con un dominio per ogni paese. */
    private const PATTERNS = [
        'google' => '/(^|\.)google\.(com?\.)?[a-z]{2,3}$/',
        'search' => '/(^|\.)(search\.yahoo\.[a-z.]+|yandex\.[a-z]{2,3}(\.[a-z]{2})?)$/',
    ];

    /** Parole riconosciute nei link pubblicati (?da=ig-bio). */
    private const WORDS = [
        'instagram' => ['ig', 'insta', 'instagram'],
        'facebook' => ['fb', 'facebook', 'messenger'],
        'google' => ['google', 'gads', 'adwords', 'gmb', 'gbp'],
        'search' => ['bing', 'duckduckgo', 'ddg', 'yahoo', 'ecosia', 'yandex', 'qwant', 'brave', 'baidu'],
        'whatsapp' => ['wa', 'whatsapp', 'wapp'],
        'tiktok' => ['tt', 'tiktok'],
        'linkedin' => ['li', 'linkedin', 'lnkd'],
        'site' => ['sito', 'alextesta', 'alextestaspace'],
    ];

    /**
     * Il nome messo nel link vince sul sito di provenienza.
     *
     * @return array{0:string,1:string} voce ed etichetta (sito o nome del link), che serve solo per "other"
     */
    public static function from(string $host, string $campaign): array
    {
        if (preg_match('/^[a-z0-9_-]{1,24}$/', $campaign) === 1) {
            $source = self::fromCampaign($campaign);
            return [$source, $source === 'other' ? $campaign : ''];
        }
        // Solo nomi di siti: niente indirizzi IP o testo libero.
        if (preg_match('/^(?=.{1,253}$)([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?\.)*[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/', $host) !== 1) {
            return ['direct', ''];
        }
        $source = self::fromHost($host);
        return [$source, $source === 'other' ? $host : ''];
    }

    private static function fromCampaign(string $campaign): string
    {
        // ChatGPT aggiunge ai link utm_source=chatgpt.com, che dal browser arriva come "chatgptcom".
        if (preg_match('/chatgpt|openai|perplexity|gemini|copilot/', $campaign) === 1) {
            return 'assistants';
        }
        $words = preg_split('/[-_]+/', $campaign, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (self::WORDS as $source => $known) {
            if (array_intersect($words, $known) !== []) {
                return $source;
            }
        }
        // Nomi attaccati, come utm_source=instagram.com che arriva senza punto.
        return preg_match('/instagram|facebook|whatsapp|tiktok|linkedin|google/', $campaign, $match) === 1 ? $match[0] : 'other';
    }

    private static function fromHost(string $host): string
    {
        foreach (self::HOSTS as $source => $domains) {
            foreach ($domains as $domain) {
                if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                    return $source;
                }
            }
        }
        foreach (self::PATTERNS as $source => $pattern) {
            if (preg_match($pattern, $host) === 1) {
                return $source;
            }
        }
        return 'other';
    }
}

/** Legge una richiesta del browser e decide se va contata. */
final class StatsRequest
{
    /** Byte massimi del corpo. */
    public const MAX_BODY = 600;

    /** Robot, anteprime dei link, strumenti di misura e browser automatici. */
    private const ROBOTS = '~(?<!cu)bot\b|crawl|spider|slurp|facebookexternalhit|facebookcatalog|meta-external'
        . '|^whatsapp|skypeuripreview|pinterest/0\.|embedly|iframely|quora link preview|vkshare'
        . '|validator|lighthouse|pagespeed|page speed|gtmetrix|pingdom|headless|phantomjs|puppeteer'
        . '|playwright|selenium|webdriver|python|curl/|wget|libwww|httpclient|okhttp|go-http|java/'
        . '|axios|node-fetch|undici|guzzle|postman|insomnia|dart:io|scrapy|ahrefs|semrush|mj12'
        . '|bytespider|-user/|oai-search|ccbot|perplexity|bingpreview'
        . '|google-|googleother|mediapartners|feedfetcher|storebot|mastodon|http\.rb|cardyb|preview~i';

    /**
     * @param array<string,mixed> $server $_SERVER
     * @param list<string> $templates id del catalogo: gli altri non vengono salvati
     * @return array{event:string,page:string,lang:string,template:string,source:string,label:string,device:string,visitor:string}|null
     */
    public static function read(string $body, array $server, array $templates): ?array
    {
        $agent = substr((string) ($server['HTTP_USER_AGENT'] ?? ''), 0, 512);
        if (strlen($body) > self::MAX_BODY || !self::isFromSite($server) || self::isRobot($agent)) {
            return null;
        }
        $data = json_decode($body, true, 4);
        $text = static fn (string $key): string => is_array($data) && is_string($data[$key] ?? null) ? $data[$key] : '';
        $event = $text('e');
        $page = $event === 'visit' ? $text('p') : 'create'; // si scarica e si condivide solo dall'editor
        if (!in_array($event, ['visit', ...StatsStore::ACTIONS], true)
            || !in_array($page, StatsStore::PAGES, true)
            || !in_array($text('l'), StatsStore::LANGS, true)) {
            return null;
        }
        [$source, $label] = StatsSource::from($text('r'), $text('c'));
        return [
            'event' => $event,
            'page' => $page,
            'lang' => $text('l'),
            'template' => in_array($text('t'), $templates, true) ? $text('t') : '',
            'source' => $source,
            'label' => $label,
            'device' => self::device($agent),
            'visitor' => self::network(self::address($server)) . "\n" . $agent,
        ];
    }

    /** Solo richieste partite dalle pagine di Cites: il browser aggiunge sempre Origin a un POST. */
    private static function isFromSite(array $server): bool
    {
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($server['HTTP_HOST'] ?? '')));
        $origin = strtolower((string) parse_url((string) ($server['HTTP_ORIGIN'] ?? ''), PHP_URL_HOST));
        return $origin !== '' && $origin === $host;
    }

    private static function isRobot(string $agent): bool
    {
        // I browser veri si presentano tutti come Mozilla/5.0.
        return !str_contains(strtolower($agent), 'mozilla/') || preg_match(self::ROBOTS, $agent) === 1;
    }

    private static function device(string $agent): string
    {
        $agent = strtolower($agent);
        if (preg_match('~ipad|tablet|kindle|silk/|playbook|nexus (7|9|10)\b~', $agent) === 1
            || (str_contains($agent, 'android') && !str_contains($agent, 'mobile'))) {
            return 'tablet';
        }
        return preg_match('~iphone|ipod|android|mobile|windows phone|iemobile|blackberry|bb10|opera mini~', $agent) === 1 ? 'phone' : 'computer';
    }

    /**
     * Indirizzo di chi visita. Davanti al sito c'è la CDN di Hostinger: se REMOTE_ADDR è il suo vale l'ultimo
     * indirizzo pubblico di X-Forwarded-For (quello aggiunto da lei), oppure X-Real-IP.
     */
    private static function address(array $server): string
    {
        $remote = self::ip((string) ($server['REMOTE_ADDR'] ?? ''));
        $real = self::ip((string) ($server['HTTP_X_REAL_IP'] ?? ''));
        $forwarded = array_map(self::ip(...), array_slice(explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')), -20));
        $public = array_values(array_filter([$real, ...$forwarded], self::isPublic(...)));
        if ($public === [] || (self::isPublic($remote) && in_array($remote, $public, true))) {
            return $remote;
        }
        return $public[count($public) - 1];
    }

    /** Forma canonica di un indirizzo, '' se non è valido. Accetta anche "ip:porta" e "[ipv6]:porta". */
    private static function ip(string $value): string
    {
        $value = (string) preg_replace(['/^\[(.+)\](:\d+)?$/', '/^([\d.]+):\d+$/'], '$1', trim($value));
        if (filter_var($value, FILTER_VALIDATE_IP) === false) {
            return '';
        }
        $binary = (string) inet_pton($value);
        if (strlen($binary) === 16 && str_starts_with($binary, str_repeat("\0", 10) . "\xff\xff")) {
            $binary = substr($binary, 12); // IPv4 scritto come IPv6
        }
        return (string) inet_ntop($binary);
    }

    /** Falso per gli indirizzi privati e riservati, tipici dei proxy interni. */
    private static function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip) !== 1;
    }

    /** Di un IPv6 conta solo la rete /64: i telefoni cambiano spesso il resto. */
    private static function network(string $ip): string
    {
        return str_contains($ip, ':') ? (string) inet_ntop(substr((string) inet_pton($ip), 0, 8) . str_repeat("\0", 8)) : $ip;
    }
}

/** I file dei giorni. */
final class StatsStore
{
    /** Prima riga di ogni file: chi lo chiede dal web riceve 404 e non vede niente. */
    public const HEADER = "<?php http_response_code(404); exit; __halt_compiler();\n";

    public const PAGES = ['home', 'create'];
    public const ACTIONS = ['download', 'share'];
    public const LANGS = ['it', 'en'];
    public const DEVICES = ['phone', 'tablet', 'computer'];

    /** Limiti al giorno, contro gli abusi: azioni per persona, persone, siti ricordati sotto "other". */
    private const MAX_ACTIONS = 100;
    private const MAX_VISITORS = 20000;
    private const MAX_LABELS = 50;

    private const KEEP_MONTHS = 24;

    /** Cosa ha già fatto oggi una persona: ogni cosa conta una volta sola. */
    private const OPENED_EDITOR = 1;
    private const DONE = ['download' => 2, 'share' => 4];

    public function __construct(private readonly string $dir)
    {
    }

    /**
     * Conta un evento letto da StatsRequest::read().
     *
     * @param array{event:string,page:string,lang:string,template:string,source:string,label:string,device:string,visitor:string} $event
     */
    public function record(array $event, ?DateTimeImmutable $now = null): void
    {
        $this->withLock(function () use ($event, $now): void {
            // L'ora si legge dentro il blocco, così un evento in coda a mezzanotte finisce nel giorno giusto.
            $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('Europe/Rome'));
            $date = $now->format('Y-m-d');
            $day = $this->load($date);
            if ($day === null) {
                $this->closePastDays($now);
                $day = self::emptyDay($date) + ['open' => ['key' => bin2hex(random_bytes(32)), 'codes' => []]];
            }
            if (isset($day['open']) && self::apply($day, $event, (int) $now->format('G'))) {
                $this->save($day);
            }
        });
    }

    /** @return array<string,mixed> */
    private static function emptyDay(string $date): array
    {
        return [
            'v' => 1,
            'day' => $date,
            'visitors' => 0,
            'hours' => array_fill(0, 24, 0), // persone nuove ora per ora
            'views' => array_fill_keys(self::PAGES, 0), // pagine viste, anche ripetute
            'editor' => 0, // persone che hanno aperto l'editor
            'makers' => 0, // persone che hanno scaricato o condiviso
            'download' => 0, // di loro, quante hanno scaricato
            'share' => 0, // e quante hanno condiviso
            'templates' => [], // persone che hanno scaricato o condiviso con quel template
            // Presi alla prima visita del giorno: la somma di ognuno è il numero di persone.
            'langs' => array_fill_keys(self::LANGS, 0),
            'devices' => array_fill_keys(self::DEVICES, 0),
            'sources' => array_fill_keys(StatsSource::ALL, 0),
            'labels' => [], // siti e nomi dei link finiti sotto "other"
        ];
    }

    /** Aggiunge l'evento ai totali; falso se non cambia niente. */
    private static function apply(array &$day, array $event, int $hour): bool
    {
        $code = substr(hash_hmac('sha256', $event['visitor'], (string) hex2bin($day['open']['key'])), 0, 16);
        $known = isset($day['open']['codes'][$code]);
        [$count, $done, $templates] = $day['open']['codes'][$code] ?? [0, 0, []];
        if ($count >= self::MAX_ACTIONS || (!$known && count($day['open']['codes']) >= self::MAX_VISITORS)) {
            return false;
        }
        if (!$known) {
            $day['visitors']++;
            $day['hours'][$hour]++;
            $day['langs'][$event['lang']]++;
            $day['devices'][$event['device']]++;
            $day['sources'][$event['source']]++;
            $label = $event['label'];
            if ($label !== '' && (isset($day['labels'][$label]) || count($day['labels']) < self::MAX_LABELS)) {
                $day['labels'][$label] = ($day['labels'][$label] ?? 0) + 1;
            }
        }
        if ($event['event'] === 'visit') {
            $day['views'][$event['page']]++;
        }
        if ($event['page'] === 'create' && ($done & self::OPENED_EDITOR) === 0) {
            $done |= self::OPENED_EDITOR;
            $day['editor']++;
        }
        if ($event['event'] !== 'visit') {
            if (($done & array_sum(self::DONE)) === 0) {
                $day['makers']++;
            }
            if (($done & self::DONE[$event['event']]) === 0) {
                $done |= self::DONE[$event['event']];
                $day[$event['event']]++;
            }
            $template = $event['template'];
            if ($template !== '' && !in_array($template, $templates, true)) {
                $templates[] = $template;
                $day['templates'][$template] = ($day['templates'][$template] ?? 0) + 1;
            }
        }
        $day['open']['codes'][$code] = [$count + 1, $done, $templates];
        return true;
    }

    private function file(string $date): string
    {
        return $this->dir . '/stats-' . $date . '.php';
    }

    /** Il giorno salvato, o null se non c'è o è rovinato. */
    private function load(string $date): ?array
    {
        $file = $this->file($date);
        if (!is_file($file)) {
            return null;
        }
        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new RuntimeException('Impossibile leggere le statistiche.');
        }
        $day = str_starts_with($raw, self::HEADER) ? json_decode(substr($raw, strlen(self::HEADER)), true) : null;
        if (!is_array($day) || ($day['day'] ?? '') !== $date) {
            return null;
        }
        // Le voci nate dopo che il file è stato scritto partono da zero.
        return array_replace_recursive(self::emptyDay($date), $day);
    }

    private function save(array $day): void
    {
        $file = $this->file($day['day']);
        // Anche il file temporaneo contiene i codici: dal web deve rispondere 404 come gli altri.
        $tmp = $this->dir . '/stats-tmp-' . bin2hex(random_bytes(4)) . '.php';
        $saved = file_put_contents($tmp, self::HEADER . json_encode($day, JSON_THROW_ON_ERROR) . "\n") !== false;
        @chmod($tmp, 0600);
        if (!$saved || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Impossibile salvare le statistiche.');
        }
    }

    /** Alla prima visita del giorno: via chiave e codici dai giorni finiti, via i file troppo vecchi. */
    private function closePastDays(DateTimeImmutable $now): void
    {
        $today = $now->format('Y-m-d');
        $oldest = $now->modify('-' . self::KEEP_MONTHS . ' months')->format('Y-m-d');
        foreach (glob($this->dir . '/stats-*.php') ?: [] as $file) {
            $date = preg_match('/stats-(\d{4}-\d{2}-\d{2})\.php$/', $file, $match) === 1 ? $match[1] : null;
            if ($date !== null && $date >= $today) {
                continue;
            }
            $day = $date !== null && $date >= $oldest ? $this->load($date) : null;
            if ($day === null) {
                // Troppo vecchio, rovinato (può contenere ancora i codici) o rimasto da una scrittura interrotta.
                @unlink($file);
            } elseif (isset($day['open'])) {
                unset($day['open']);
                $this->save($day);
            }
        }
    }

    /** @param callable():void $work */
    private function withLock(callable $work): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new RuntimeException('Cartella dati non disponibile.');
        }
        $lock = fopen($this->dir . '/stats.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Impossibile bloccare le statistiche.');
        }
        try {
            flock($lock, LOCK_EX);
            $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
