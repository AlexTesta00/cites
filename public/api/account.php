<?php

declare(strict_types=1);

/*
 * GET  /api/account                                       -> chi è entrato
 * POST /api/account {"do": "code", "email", "lang"}       -> manda il codice di 6 cifre
 *                   {"do": "enter", "email", "code"}      -> controlla il codice e apre la sessione
 *                   {"do": "withdraw", "payment", "name"} -> recede dall'acquisto del Pro
 *                   {"do": "leave"}                       -> esce
 *                   {"do": "delete"}                      -> cancella l'account
 *
 * La risposta a "code" è la stessa per chi è già iscritto e per chi non lo è: da fuori non si scopre chi usa Cites.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/session.php';
require dirname(__DIR__) . '/includes/api.php';
require dirname(__DIR__) . '/includes/PurchaseMail.php';

api_start(['GET', 'POST']);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        api_reply(200, account_state(current_account()));
    }
    if (!is_same_origin()) {
        api_reply(403, ['error' => 'forbidden']);
    }
    $body = api_body();
    $now = time();

    switch ($body['do'] ?? '') {
        case 'code':
            $email = is_string($body['email'] ?? null) ? Accounts::normalizeEmail($body['email']) : null;
            if ($email === null) {
                api_reply(400, ['error' => 'email']);
            }
            $settings = Settings::current();
            $mailer = new Mailer($settings->mail, $settings->dir);
            if (!$mailer->isReady()) {
                $settings->report('codice non mandato: la posta non è configurata');
                api_reply(503, ['error' => 'mail']);
            }
            $network = StatsRequest::network(StatsRequest::address($_SERVER));
            $result = accounts()->newCode($email, $network, $settings->mail['daily_max'], $now);
            if ($result['status'] === 'wait') {
                api_reply(429, ['error' => 'wait', 'seconds' => $result['seconds']]);
            }
            if ($result['status'] !== 'ok') {
                $settings->report('codice non mandato: ' . ($result['status'] === 'full' ? 'finite le email di oggi' : 'troppe richieste dalla stessa persona o rete'));
                api_reply(429, ['error' => $result['status']]);
            }
            try {
                $lang = ($body['lang'] ?? '') === 'en' ? 'en' : 'it';
                $mailer->send($email, LoginMail::compose($result['code'], $lang, Accounts::CODE_MINUTES));
            } catch (MailException $error) {
                accounts()->cancelCode($email, $network, $now);
                $settings->report('codice non mandato: ' . $error->getMessage());
                api_reply(503, ['error' => 'mail']);
            }
            api_reply(200, ['ok' => true, 'seconds' => Accounts::RESEND_SECONDS]);

        case 'enter':
            $email = is_string($body['email'] ?? null) ? Accounts::normalizeEmail($body['email']) : null;
            $code = is_string($body['code'] ?? null) ? (string) preg_replace('/\D/', '', $body['code']) : '';
            if ($email === null || strlen($code) !== 6) {
                api_reply(400, ['error' => 'code']);
            }
            $result = accounts()->checkCode($email, $code, $now);
            if ($result['status'] === 'wrong') {
                api_reply(401, ['error' => 'wrong', 'left' => $result['left']]);
            }
            if ($result['status'] === 'expired') {
                api_reply(410, ['error' => 'expired']);
            }
            sign_in((int) $result['user']['id']);
            api_answer(200, account_state(account_view($result['user'])));
            send_letters($now);
            break;

        case 'withdraw':
            $account = current_account();
            if ($account === null) {
                api_reply(401, ['error' => 'signed_out']);
            }
            $name = is_string($body['name'] ?? null) ? mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', $body['name'])), 0, 80) : '';
            if ($name === '') {
                api_reply(400, ['error' => 'name']);
            }
            $payment = is_string($body['payment'] ?? null) ? $body['payment'] : '';
            if (!accounts()->withdraw($account['id'], $payment, $name, $now)) {
                api_reply(409, ['error' => 'closed']);
            }
            $fresh = account_view((array) accounts()->userById($account['id']));
            api_answer(200, account_state($fresh) + ['withdrawn' => ['at' => $now, 'until' => ProOffer::lastDay($now)]]);
            send_letters($now);
            break;

        case 'leave':
            sign_out();
            api_reply(200, account_state(null));

        case 'delete':
            $account = current_account();
            if ($account === null) {
                api_reply(401, ['error' => 'signed_out']);
            }
            accounts()->deleteUser($account['id']);
            sign_out();
            api_reply(200, account_state(null));

        default:
            api_reply(400, ['error' => 'bad_request']);
    }
} catch (Throwable $error) {
    Settings::current()->report('account: ' . $error->getMessage());
    api_reply(503, ['error' => 'unavailable']);
}
