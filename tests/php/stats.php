<?php

declare(strict_types=1);

/*
 * Test delle statistiche di visita. Li avvia run.php, che fornisce $check.
 */

require __DIR__ . '/../../public/includes/Stats.php';

$iphone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1';
$windows = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
$read = static fn (array|string $body, array $server = []): ?array => StatsRequest::read(
    is_array($body) ? (string) json_encode($body) : $body,
    $server + [
        'HTTP_HOST' => 'cites.alextesta.space',
        'HTTP_ORIGIN' => 'https://cites.alextesta.space',
        'HTTP_USER_AGENT' => $iphone,
        'REMOTE_ADDR' => '93.40.1.10',
    ],
    ['porcellana', 'polvere'],
);
$home = ['e' => 'visit', 'p' => 'home', 'l' => 'it', 'r' => 'l.instagram.com', 'c' => ''];
$editor = ['e' => 'visit', 'p' => 'create', 'l' => 'it', 'r' => '', 'c' => ''];
$download = ['e' => 'download', 'l' => 'it', 't' => 'porcellana'];
$share = ['e' => 'share', 'l' => 'it', 't' => 'polvere'];

echo 'StatsRequest' . PHP_EOL;
$event = $read($home);
$check('legge una visita', $event !== null && [$event['page'], $event['lang'], $event['device'], $event['source']] === ['home', 'it', 'phone', 'instagram']);
$check('legge un download con il suo template', ($read($download)['template'] ?? '') === 'porcellana');
$check('un template fuori catalogo non passa', ($read(['t' => 'La mia frase'] + $download)['template'] ?? null) === '');
$check('frase e autore non passano', $read($download + ['text' => 'La mia frase', 'author' => 'Io']) === $read($download));
foreach (['un evento sconosciuto' => ['e' => 'altro'], 'una pagina sconosciuta' => ['p' => 'privacy'], 'una lingua sconosciuta' => ['l' => 'fr'], 'un valore che non è testo' => ['e' => ['visit']]] as $what => $change) {
    $check('scarta ' . $what, $read($change + $home) === null);
}
$check('scarta un corpo rotto', $read('{rotto') === null);
$check('scarta un corpo troppo lungo', $read(['r' => str_repeat('a', StatsRequest::MAX_BODY)] + $home) === null);
$check('scarta chi arriva da un altro sito', $read($home, ['HTTP_ORIGIN' => 'https://example.com']) === null);
$check('scarta chi non dice da dove arriva', $read($home, ['HTTP_ORIGIN' => '']) === null);

$robots = [
    'Googlebot' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'GPTBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
    'un assistente AI che apre la pagina per qualcuno' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; MistralAI-User/1.0; +https://docs.mistral.ai/robots)',
    'l’anteprima di WhatsApp' => 'WhatsApp/2.25.3 A',
    'l’anteprima di Facebook' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'un browser automatico' => str_replace('Chrome/', 'HeadlessChrome/', $windows),
    'uno script' => 'curl/8.9.1',
    'chi non dice chi è' => '',
];
foreach ($robots as $name => $agent) {
    $check('non conta ' . $name, $read($home, ['HTTP_USER_AGENT' => $agent]) === null);
}
$devices = [
    'phone' => str_replace(['iPhone; CPU iPhone OS 18_5 like Mac OS X', 'Version/18.5 '], ['Linux; Android 14; CUBOT P80', ''], $iphone),
    'tablet' => 'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
    'computer' => $windows,
];
foreach ($devices as $device => $agent) {
    $check('riconosce il dispositivo: ' . $device, ($read($home, ['HTTP_USER_AGENT' => $agent])['device'] ?? '') === $device);
}

echo 'StatsSource' . PHP_EOL;
$sources = [
    ['', '', 'direct', ''],
    ['www.alextesta.space', '', 'site', ''],
    ['com.instagram.android', '', 'instagram', ''],
    ['www.google.it', '', 'google', ''],
    ['gemini.google.com', '', 'assistants', ''],
    ['it.search.yahoo.com', '', 'search', ''],
    ['blog.example.com', '', 'other', 'blog.example.com'],
    ['notinstagram.com', '', 'other', 'notinstagram.com'],
    ['192.168.1.20', '', 'direct', ''],
    ['<b>testo libero</b>', '', 'direct', ''],
    ['www.google.it', 'ig-bio', 'instagram', ''],
    ['', 'instagramcom', 'instagram', ''],
    ['', 'chatgptcom', 'assistants', ''],
    ['', 'volantino', 'other', 'volantino'],
];
foreach ($sources as [$host, $campaign, $source, $label]) {
    $check(trim("$host $campaign") . ' → ' . $source, StatsSource::from($host, $campaign) === [$source, $label]);
}

echo 'StatsStore' . PHP_EOL;
$dir = sys_get_temp_dir() . '/cites-stats-' . bin2hex(random_bytes(4));
$stats = new StatsStore($dir);
$file = static fn (string $date): string => $dir . '/stats-' . $date . '.php';
$day = static fn (string $date): array => (array) json_decode(substr((string) file_get_contents($file($date)), strlen(StatsStore::HEADER)), true);
$count = static function (array $body, string $time, array $server = []) use ($read, $stats): void {
    $stats->record($read($body, $server) ?? throw new LogicException('Evento di prova non valido.'), new DateTimeImmutable($time));
};

$count($home, '2026-12-24 09:10 Europe/Rome');
$count($home, '2026-12-24 09:12 Europe/Rome');
$count($editor, '2026-12-24 10:00 Europe/Rome');
$count($editor, '2026-12-24 18:00 Europe/Rome');
$today = $day('2026-12-24');
$check('la stessa persona conta una volta al giorno', $today['visitors'] === 1 && $today['editor'] === 1);
$check('le pagine viste contano tutte', $today['views'] === ['home' => 2, 'create' => 2]);
$check('provenienza e ora sono quelle della prima visita', $today['sources']['instagram'] === 1 && $today['sources']['direct'] === 0 && $today['hours'][9] === 1 && array_sum($today['hours']) === 1);

$count($download, '2026-12-24 10:05 Europe/Rome');
$count($download, '2026-12-24 10:06 Europe/Rome');
$count($share, '2026-12-24 10:07 Europe/Rome');
$today = $day('2026-12-24');
$check('chi scarica e condivide è una persona sola', [$today['makers'], $today['download'], $today['share']] === [1, 1, 1]);
$check('ogni template conta una volta per persona', $today['templates'] === ['porcellana' => 1, 'polvere' => 1]);

$count($home, '2026-12-24 11:00 Europe/Rome', ['HTTP_USER_AGENT' => $windows]);
$check('un altro browser è un’altra persona', $day('2026-12-24')['visitors'] === 2);
$count($home, '2026-12-24 11:00 Europe/Rome', ['REMOTE_ADDR' => '2a01:e11:1:2::a']);
$count($home, '2026-12-24 11:01 Europe/Rome', ['REMOTE_ADDR' => '2a01:e11:1:2:ffff::b']);
$check('la stessa rete IPv6 è la stessa persona', $day('2026-12-24')['visitors'] === 3);
$count($home, '2026-12-24 11:10 Europe/Rome', ['REMOTE_ADDR' => '91.108.0.1', 'HTTP_X_FORWARDED_FOR' => '93.40.1.10']);
$check('dietro la CDN vale l’indirizzo di chi visita', $day('2026-12-24')['visitors'] === 3);
$count($home, '2026-12-24 11:11 Europe/Rome', ['REMOTE_ADDR' => '91.108.0.1', 'HTTP_X_FORWARDED_FOR' => '93.40.1.11']);
$check('due persone dietro la CDN restano due', $day('2026-12-24')['visitors'] === 4);
$count($home, '2026-12-24 11:20 Europe/Rome', ['REMOTE_ADDR' => '93.40.1.12', 'HTTP_USER_AGENT' => $windows]);
$today = $day('2026-12-24');
$check('lingue, dispositivi e provenienze sommano ai visitatori', array_map(array_sum(...), [$today['langs'], $today['devices'], $today['sources']]) === [5, 5, 5] && $today['visitors'] === 5);

$raw = (string) file_get_contents($file('2026-12-24'));
$check('su disco non ci sono IP né browser', preg_match('/93\.40|91\.108|2a01|Mozilla|iPhone|Windows/i', $raw) === 0);
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file('2026-12-24')), $output, $status);
$check('dal web il file non mostra niente', $output === [] && $status === 0);

$key = $today['open']['key'];
$count($home, '2026-12-24 23:30 UTC');
$check('il giorno cambia a mezzanotte di Roma', $day('2026-12-25')['visitors'] === 1 && $day('2026-12-25')['hours'][0] === 1);
$check('il giorno dopo la chiave è un’altra', $day('2026-12-25')['open']['key'] !== $key);
$closed = $day('2026-12-24');
unset($today['open']);
$check('del giorno finito restano solo i totali', $closed === $today && !str_contains((string) file_get_contents($file('2026-12-24')), $key));

file_put_contents($file('2024-12-20'), $raw);
file_put_contents($file('2026-12-20'), StatsStore::HEADER . '{rotto');
file_put_contents($dir . '/stats-tmp-0a1b2c3d.php', $raw);
$count($home, '2026-12-26 08:00 Europe/Rome');
$check('dopo 24 mesi, o se è rovinato, un file viene cancellato', array_map(basename(...), glob($dir . '/stats-*.php') ?: []) === ['stats-2026-12-24.php', 'stats-2026-12-25.php', 'stats-2026-12-26.php']);

for ($i = 0; $i < 120; $i++) {
    $count($home, '2026-12-26 08:01 Europe/Rome');
}
$check('oltre cento azioni al giorno una persona non conta più', $day('2026-12-26')['views']['home'] === 100);

array_map('unlink', glob($dir . '/*') ?: []);
rmdir($dir);
