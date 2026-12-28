<?php

declare(strict_types=1);

/*
 * Testi delle pagine: le due lingue dicono le stesse cose e nessuna pagina usa un testo che non c'è. Incluso da run.php.
 */

echo 'Testi' . PHP_EOL;
$italian = require CITES_PUBLIC . '/includes/i18n/it.php';
$english = require CITES_PUBLIC . '/includes/i18n/en.php';
$check('stesse voci in italiano e in inglese', array_diff_key($italian, $english) === [] && array_diff_key($english, $italian) === []);

$missing = [];
$pages = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CITES_PUBLIC, FilesystemIterator::SKIP_DOTS));
foreach ($pages as $page) {
    if ($page->getExtension() !== 'php') {
        continue;
    }
    preg_match_all('/\bte?\(\'([a-z]+(?:\.[\w-]+)+)\'[,)]/i', (string) file_get_contents($page->getPathname()), $used);
    foreach (array_diff($used[1], array_keys($italian)) as $key) {
        $missing[] = $page->getFilename() . ' ' . $key;
    }
}
$check('ogni testo usato nelle pagine esiste' . ($missing === [] ? '' : ': ' . implode(', ', $missing)), $missing === []);

preg_match('/\$sections = \[([^\]]+)\]/', (string) file_get_contents(CITES_PUBLIC . '/privacy.php'), $match);
preg_match_all('/\'(\w+)\'/', $match[1] ?? '', $sections);
$check('ogni capitolo della privacy ha titolo e testo', $sections[1] !== [] && array_filter($sections[1], static fn (string $key): bool => !isset($italian["privacy.$key.title"], $italian["privacy.$key.text"])) === []);
$marks = static function (string $text): array {
    preg_match_all('/\{\w+\}/', $text, $found);
    sort($found[0]);
    return array_unique($found[0]);
};
$check('le due lingue usano gli stessi segnaposto', array_filter(array_keys($italian), static fn (string $key): bool => $marks($italian[$key]) != $marks($english[$key] ?? '')) === []);
