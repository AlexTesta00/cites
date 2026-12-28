<?php

declare(strict_types=1);

/*
 * Chi sta usando Cites: cookie della sessione e account collegato.
 *
 * L'unico cookie del sito è questo, e nasce solo quando si entra. Non lo leggono gli script e non passa ad altri siti.
 */

require_once __DIR__ . '/Accounts.php';
require_once __DIR__ . '/Pro.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Stats.php';

function accounts(): Accounts
{
    static $accounts = null;
    return $accounts ??= new Accounts(Settings::current()->dir . '/accounts.sqlite');
}

function is_https(): bool
{
    return ($_SERVER['HTTPS'] ?? 'off') === 'on' || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Con __Host- il browser accetta il cookie solo da questo dominio e solo in https: gli altri sottodomini non possono sostituirlo. */
function session_cookie_name(): string
{
    return is_https() ? '__Host-cites' : 'cites';
}

function send_session_cookie(string $token, int $expires): void
{
    setcookie(session_cookie_name(), $token, ['expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/**
 * L'account di chi ha aperto la pagina; null se non è entrato. Va chiamata prima di scrivere la pagina, perché può
 * rinnovare il cookie. Se l'archivio non risponde la pagina funziona lo stesso, come per chi non è entrato.
 *
 * @return array{id:int,email:string,pro:bool,owner:bool,purchase:array{id:string,at:int,until:int}|null}|null
 */
function current_account(): ?array
{
    static $account = false;
    if ($account !== false) {
        return $account;
    }
    $account = null;
    $token = $_COOKIE[session_cookie_name()] ?? '';
    if (!is_string($token) || $token === '') {
        return null;
    }
    try {
        $now = time();
        $session = accounts()->session($token, $now);
        if ($session === null) {
            send_session_cookie('', 1);
            return null;
        }
        if ($session['renewed']) {
            send_session_cookie($token, $now + Accounts::SESSION_DAYS * 86400);
        }
        $account = account_view($session['user']);
    } catch (Throwable $error) {
        Settings::current()->report('account: ' . $error->getMessage());
    }
    return $account;
}

/**
 * @param array<string,mixed> $user riga dell'archivio
 * @return array{id:int,email:string,pro:bool,owner:bool,purchase:array{id:string,at:int,until:int}|null}
 */
function account_view(array $user): array
{
    $owner = Settings::current()->isOwner((string) $user['email']);
    $purchase = $user['payment'] === null ? null : accounts()->purchaseToWithdraw((int) $user['id'], time());
    return [
        'id' => (int) $user['id'],
        'email' => (string) $user['email'],
        'pro' => $owner || (int) $user['pro'] === 1, // chi gestisce il sito ha sempre il Pro
        'owner' => $owner,
        // L'acquisto da cui può ancora recedere, e fino a quando.
        'purchase' => $purchase === null ? null : ['id' => (string) $purchase['payment'], 'at' => (int) $purchase['bought_at'], 'until' => ProOffer::lastDay((int) $purchase['bought_at'])],
    ];
}

/**
 * Quello che la pagina può sapere dell'account. L'indirizzo di /gestione arriva solo a chi gestisce il sito.
 *
 * @param array{id:int,email:string,pro:bool,owner:bool,purchase:array{id:string,at:int,until:int}|null}|null $account
 * @return array<string,mixed>
 */
function account_state(?array $account): array
{
    if ($account === null) {
        return ['signedIn' => false];
    }
    return ['signedIn' => true, 'email' => $account['email'], 'pro' => $account['pro']]
        + ($account['purchase'] !== null ? ['purchase' => $account['purchase']] : [])
        + ($account['owner'] ? ['manage' => '/gestione'] : []);
}

function sign_in(int $userId): void
{
    $now = time();
    send_session_cookie(accounts()->openSession($userId, $now), $now + Accounts::SESSION_DAYS * 86400);
}

function sign_out(): void
{
    $token = $_COOKIE[session_cookie_name()] ?? '';
    if (is_string($token) && $token !== '') {
        accounts()->closeSession($token);
    }
    send_session_cookie('', 1);
}

/** Prezzo di lancio ancora valido? Se l'archivio non risponde decide solo la data. */
function is_launch_price(): bool
{
    $bought = 0;
    if (Settings::current()->canSell()) {
        try {
            $bought = accounts()->totals()['bought'];
        } catch (Throwable $error) {
            Settings::current()->report('prezzo: ' . $error->getMessage());
        }
    }
    return ProOffer::isLaunch($bought, time());
}

/** @return array{open:bool,launch:bool,price:string,full:string} quanto costa oggi il Pro, scritto nella lingua indicata */
function pro_offer(string $lang): array
{
    $launch = is_launch_price();
    return [
        'open' => Settings::current()->canSell(),
        'launch' => $launch,
        'price' => ProOffer::price($launch ? ProOffer::LAUNCH : ProOffer::FULL, $lang),
        'full' => ProOffer::price(ProOffer::FULL, $lang),
    ];
}

/** Vero se la richiesta parte dalle pagine di Cites e non da un altro sito. */
function is_same_origin(): bool
{
    $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    $origin = strtolower((string) parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), PHP_URL_HOST));
    $site = (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    return $origin !== '' && $origin === $host && ($site === '' || $site === 'same-origin');
}
