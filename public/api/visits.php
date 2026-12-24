<?php

declare(strict_types=1);

/*
 * POST /api/visits  {"e": "visit", "p": "home" | "create", "l": "it" | "en", "r": sito di provenienza, "c": nome nel link}
 *                   {"e": "download" | "share", "l": "it" | "en", "t": id del template}
 *
 * Risponde sempre 204, anche se la richiesta non va contata, e subito: il conteggio avviene a risposta
 * già chiusa, così non rallenta la pagina. Cosa viene salvato è spiegato in includes/Stats.php.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/Counter.php';
require dirname(__DIR__) . '/includes/Stats.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

// Il corpo va letto prima di chiudere la risposta.
$body = (string) file_get_contents('php://input', false, null, 0, StatsRequest::MAX_BODY + 1);
ignore_user_abort(true);
http_response_code(204);
if (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} elseif (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

try {
    // Ogni visita, contata o no, fa anche scadere le impronte IP lasciate dal contatore nei giorni passati.
    (new RateLimiter(CITES_STORAGE))->forgetPastDays(time());

    $catalogue = CITES_PUBLIC . '/includes/templates.json'; // scritto da npm run build
    $templates = is_file($catalogue) ? json_decode((string) file_get_contents($catalogue), true) : null;
    $event = StatsRequest::read($body, $_SERVER, is_array($templates) ? array_keys($templates) : []);
    if ($event !== null) {
        (new StatsStore(CITES_STORAGE))->record($event);
    }
} catch (Throwable $error) {
    error_log('Cites stats: ' . $error->getMessage());
}
