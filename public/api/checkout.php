<?php

declare(strict_types=1);

/*
 * POST /api/checkout {"lang"} -> {"url": pagina di pagamento di Whop}
 * Solo per chi è entrato e non ha già il Pro. Finché l'acquisto è chiuso risponde "soon".
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/session.php';
require dirname(__DIR__) . '/includes/api.php';

api_start(['POST']);

try {
    if (!is_same_origin()) {
        api_reply(403, ['error' => 'forbidden']);
    }
    $account = current_account();
    if ($account === null) {
        api_reply(401, ['error' => 'signed_out']);
    }
    if ($account['pro']) {
        api_reply(409, ['error' => 'already_pro']);
    }
    $settings = Settings::current();
    if (!$settings->canSell()) {
        api_reply(409, ['error' => 'soon']);
    }
    $lang = (api_body()['lang'] ?? '') === 'en' ? 'en' : 'it';
    $launch = $settings->whop['launch_variant'];
    $variant = $launch !== '' && is_launch_price() ? $launch : $settings->whop['full_variant'];
    $url = (new WhopCheckout($settings->whop))->create($account['id'], $variant, page_url('create', $lang) . '?pro=ok', $lang);
    api_reply(200, ['url' => $url]);
} catch (Throwable $error) {
    Settings::current()->report('acquisto: ' . $error->getMessage());
    api_reply(503, ['error' => 'unavailable']);
}
