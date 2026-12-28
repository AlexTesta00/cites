<?php

declare(strict_types=1);

/*
 * Parti comuni degli indirizzi /api che riguardano gli account: rispondono in JSON e non restano in nessuna cache.
 */

/** @param list<string> $methods metodi accettati */
function api_start(array $methods): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        api_reply(405, ['error' => 'method_not_allowed']);
    }
}

/** @param array<string,mixed> $body */
function api_reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Risponde e va avanti: quello che viene dopo, di solito un'email, non fa aspettare nessuno. Dove il server non lo
 * permette (in locale) la risposta arriva alla fine.
 *
 * @param array<string,mixed> $body
 */
function api_answer(int $status, array $body): void
{
    ignore_user_abort(true);
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $finish) {
        if (function_exists($finish)) {
            $finish();
            return;
        }
    }
}

/** @return array<string,mixed> corpo della richiesta; vuoto se non è JSON o è troppo lungo */
function api_body(int $max = 2048): array
{
    $raw = (string) file_get_contents('php://input', false, null, 0, $max + 1);
    $data = strlen($raw) <= $max ? json_decode($raw, true, 8) : null;
    return is_array($data) ? $data : [];
}
