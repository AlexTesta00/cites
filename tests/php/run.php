<?php

declare(strict_types=1);

/*
 * Test minimi del contatore, delle statistiche, degli account e degli indirizzi dei file, senza dipendenze: php tests/php/run.php
 */

require __DIR__ . '/../../public/includes/Counter.php';
require __DIR__ . '/../../public/includes/bootstrap.php';

$failures = 0;
$check = static function (string $name, bool $ok) use (&$failures): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
};

$dir = sys_get_temp_dir() . '/cites-test-' . bin2hex(random_bytes(4));
mkdir($dir);

echo 'CounterStore' . PHP_EOL;
$store = new CounterStore($dir);
$check('parte da zero', $store->read() === ['people' => 0, 'images' => 0]);
$check('somma persone e immagini', $store->add(1, 3) === ['people' => 1, 'images' => 3]);
$check('ignora valori negativi', $store->add(-5, -2) === ['people' => 1, 'images' => 3]);
$check('i totali restano su disco', (new CounterStore($dir))->read() === ['people' => 1, 'images' => 3]);
file_put_contents($dir . '/counter.json', '{rotto');
$check('un file corrotto riparte da zero', $store->read() === ['people' => 0, 'images' => 0]);

echo 'RateLimiter' . PHP_EOL;
$limiter = new RateLimiter($dir, minInterval: 2, dailyMax: 3);
$now = 1_800_000_000;
$check('prima richiesta accettata', $limiter->allow('203.0.113.7', $now));
$check('richiesta troppo ravvicinata respinta', !$limiter->allow('203.0.113.7', $now + 1));
$check('altro indirizzo indipendente', $limiter->allow('198.51.100.4', $now + 1));
$check('dopo l’intervallo accettata', $limiter->allow('203.0.113.7', $now + 3));
$check('terza accettata', $limiter->allow('203.0.113.7', $now + 6));
$check('oltre il massimo giornaliero respinta', !$limiter->allow('203.0.113.7', $now + 9));
$check('il giorno dopo si riparte', $limiter->allow('203.0.113.7', $now + 86400));
$state = json_decode((string) file_get_contents($dir . '/ratelimit.json'), true);
$check('nessun IP in chiaro su disco', !str_contains((string) json_encode($state), '203.0.113.7'));
$check('la chiave non è in ratelimit.json', is_array($state) && !array_key_exists('key', $state));
$check('il segreto è un file PHP', str_starts_with((string) file_get_contents($dir . '/secret.php'), '<?php'));

$later = $now + 86400 + 100;
$check('accettata con il primo limitatore', $limiter->allow('198.51.100.4', $later));
$check('il segreto resta lo stesso per un nuovo limitatore', !(new RateLimiter($dir, minInterval: 2, dailyMax: 3))->allow('198.51.100.4', $later + 1));

file_put_contents($dir . '/ratelimit.json', (string) json_encode(['day' => gmdate('Y-m-d', $later), 'key' => str_repeat('a', 64), 'hits' => []]));
$limiter->allow('192.0.2.1', $later + 10);
$state = json_decode((string) file_get_contents($dir . '/ratelimit.json'), true);
$check('il vecchio formato perde la chiave e riparte', is_array($state) && !array_key_exists('key', $state) && count($state['hits']) === 1);

file_put_contents($dir . '/secret.php', "<?php return 'rotto'");
$check('un segreto rovinato viene rifatto', $limiter->allow('192.0.2.1', $later + 86400));
$check('il nuovo segreto è valido', preg_match("/return '[0-9a-f]{64}';/", (string) file_get_contents($dir . '/secret.php')) === 1);

$file = $dir . '/ratelimit.json';
$hits = static fn (): array => json_decode((string) file_get_contents($file), true)['hits'];
$day = $later + 5 * 86400;
$limiter->allow('192.0.2.1', $day);
touch($file, $day);
$limiter->forgetPastDays($day + 60);
$check('nello stesso giorno le impronte restano', count($hits()) === 1 && !$limiter->allow('192.0.2.1', $day + 1));
$limiter->forgetPastDays($day + 86400);
$check('alla prima visita del giorno dopo spariscono, senza aspettare un download', $hits() === []);
$check('dopo la cancellazione il limite funziona ancora', $limiter->allow('192.0.2.1', $day + 86400) && !$limiter->allow('192.0.2.1', $day + 86401));
touch($file, $day);
$limiter->forgetPastDays($day + 86460);
$check('un download arrivato nel frattempo non si perde', count($hits()) === 1);
unlink($file);
$limiter->forgetPastDays($day + 86400);
$check('se non c’è niente da cancellare non crea il file', !is_file($file));

array_map('unlink', glob($dir . '/*') ?: []);
rmdir($dir);

echo 'Indirizzi di stili e script' . PHP_EOL;
$url = asset('js/editor/main.js');
$check('l’impronta sta nel percorso', preg_match('#^/assets/v-[0-9a-f]{10}/js/editor/main\.js$#', $url) === 1);
$check('è la stessa per tutti i file', dirname($url, 3) === dirname(asset('js/home.js'), 2));
$rule = preg_match('/^\s*RewriteRule (\S+assets\S+) assets\/\$1 \[L\]/m', (string) file_get_contents(CITES_PUBLIC . '/.htaccess'), $match) === 1 ? $match[1] : '(?!)';
$check('.htaccess la riconosce e trova il file', preg_replace('#' . $rule . '#', 'assets/$1', ltrim($url, '/')) === 'assets/js/editor/main.js');

$root = sys_get_temp_dir() . '/cites-assets-' . bin2hex(random_bytes(4));
mkdir($root . '/js/engine', 0777, true);
file_put_contents($root . '/js/main.js', "import './engine/a.js';");
file_put_contents($root . '/js/engine/a.js', 'export const a = 1;');
touch($root . '/js/engine/a.js', 1_800_000_000);
clearstatcache();
$before = assets_fingerprint($root);
$check('resta uguale se non cambia niente', assets_fingerprint($root) === $before);
touch($root . '/js/engine/a.js', 1_800_000_060);
clearstatcache();
$check('cambia se cambia un modulo interno', assets_fingerprint($root) !== $before);
unlink($root . '/js/engine/a.js');
unlink($root . '/js/main.js');
rmdir($root . '/js/engine');
rmdir($root . '/js');
rmdir($root);

require __DIR__ . '/stats.php';
require __DIR__ . '/account.php';
require __DIR__ . '/texts.php';

if ($failures > 0) {
    echo PHP_EOL . $failures . ' test falliti' . PHP_EOL;
    exit(1);
}
echo PHP_EOL . 'Tutti i test PHP sono passati' . PHP_EOL;
