<?php

declare(strict_types=1);

/*
 * POST /api/whop: gli avvisi di Whop (pagamento riuscito, rimborso, contestazione).
 *
 * Vale solo un avviso firmato con il segreto delle impostazioni. Whop vuole una risposta entro 5 secondi e, se non la
 * riceve, riprova per tre giorni: per questo un errore risponde 500, e lo stesso avviso ricevuto due volte conta una.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/session.php';
require dirname(__DIR__) . '/includes/api.php';

api_start(['POST']);

try {
    $whop = Settings::current()->whop;
    $body = (string) file_get_contents('php://input', false, null, 0, 262144);
    $id = (string) ($_SERVER['HTTP_WEBHOOK_ID'] ?? '');
    $now = time();
    if (!WhopNotice::isAuthentic($whop['webhook_secret'], $id, (string) ($_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? ''), (string) ($_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? ''), $body, $now)) {
        api_reply(401, ['error' => 'signature']);
    }
    $event = json_decode($body, true);
    if (!is_array($event)) {
        api_reply(400, ['error' => 'bad_request']);
    }
    $done = 'repeated';
    accounts()->once($id, $now, static function () use ($event, $whop, $now, &$done): void {
        $variants = array_values(array_filter([$whop['launch_variant'], $whop['full_variant']]));
        $done = WhopNotice::apply(accounts(), $event, $variants, $now);
    });
    api_reply(200, ['done' => $done]);
} catch (Throwable $error) {
    Settings::current()->report('avviso di Whop: ' . $error->getMessage());
    api_reply(500, ['error' => 'unavailable']);
}
