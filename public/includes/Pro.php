<?php

declare(strict_types=1);

/*
 * Cites Pro: prezzo e acquisto con Whop.
 *
 * Si paga una volta sola. Il pulsante crea una pagina di pagamento di Whop legata all'account di chi compra; quando il
 * pagamento va a buon fine Whop avvisa api/whop.php, che accende il Pro. La carta non passa mai da Cites.
 */

/** Quanto costa oggi. */
final class ProOffer
{
    public const FULL = 14.99;
    public const LAUNCH = 9.99;
    /** Il prezzo di lancio vale per i primi cento, e comunque non oltre il 31 gennaio 2027. */
    public const LAUNCH_SEATS = 100;
    public const LAUNCH_ENDS = '2027-02-01T00:00:00+01:00';
    /** Giorni per ripensarci e per rimborsare chi ci ripensa (Codice del consumo, artt. 52 e 56). */
    public const WITHDRAW_DAYS = 14;
    /** I capitoli delle condizioni di vendita, nell'ordine in cui si leggono. */
    public const TERMS = ['seller', 'what', 'price', 'withdraw', 'form', 'guarantee', 'minor', 'law'];

    public static function isLaunch(int $bought, int $now): bool
    {
        return $bought < self::LAUNCH_SEATS && $now < strtotime(self::LAUNCH_ENDS);
    }

    public static function price(float $amount, string $lang): string
    {
        return $lang === 'en' ? '€' . number_format($amount, 2, '.', '') : number_format($amount, 2, ',', '') . "\u{00A0}€"; // spazio che non va a capo
    }

    /**
     * Fine dell'ultimo giorno utile, in Italia: quattordici giorni dopo quello indicato, che non conta. Se cade nel fine
     * settimana si arriva al lunedì.
     */
    public static function lastDay(int $from): int
    {
        $day = (new DateTimeImmutable('@' . $from))->setTimezone(new DateTimeZone('Europe/Rome'))->modify('+' . self::WITHDRAW_DAYS . ' days');
        while ((int) $day->format('N') > 5) {
            $day = $day->modify('+1 day');
        }
        return $day->setTime(23, 59, 59)->getTimestamp();
    }

    /** Il sito accetta il recesso per tre giorni in più: se l'ultimo è festivo la legge lo sposta in avanti. */
    public static function canWithdraw(int $boughtAt, int $now): bool
    {
        return $now <= self::lastDay($boughtAt) + 3 * 86400;
    }
}

/** Crea la pagina di pagamento. */
final class WhopCheckout
{
    /** Versione delle API per cui è scritto questo codice: fissarla evita sorprese quando Whop le cambia. */
    public const API_VERSION = '2026-12-23';

    /**
     * @param array{sandbox:bool,api_key:string,account_id:string} $whop
     * @param (Closure(string,array<string,mixed>,string):array{int,string})|null $post usato dai test al posto della rete
     */
    public function __construct(private readonly array $whop, private readonly ?Closure $post = null)
    {
    }

    /** @return string indirizzo della pagina di pagamento, su whop.com */
    public function create(int $userId, string $variant, string $returnUrl, string $lang): string
    {
        $body = [
            'variant_id' => $variant,
            'redirect_url' => $returnUrl,
            // Tornano indietro nell'avviso di pagamento: a quale account dare il Pro e in che lingua scrivergli.
            'metadata' => ['cites_user' => (string) $userId, 'cites_lang' => $lang],
        ];
        if ($this->whop['account_id'] !== '') {
            $body['account_id'] = $this->whop['account_id'];
        }
        $url = 'https://' . ($this->whop['sandbox'] ? 'sandbox-api' : 'api') . '.whop.com/api/v1/checkout_configurations';
        [$status, $answer] = $this->post !== null ? ($this->post)($url, $body, $this->whop['api_key']) : self::request($url, $body, $this->whop['api_key']);
        $data = json_decode($answer, true);
        $page = is_array($data) && is_string($data['purchase_url'] ?? null) ? $data['purchase_url'] : '';
        if (str_starts_with($page, '/')) {
            $page = 'https://' . ($this->whop['sandbox'] ? 'sandbox.' : '') . 'whop.com' . $page;
        }
        if ($status < 200 || $status > 299 || preg_match('#^https://([a-z0-9-]+\.)*whop\.com/#', $page) !== 1) {
            throw new RuntimeException('Whop non ha creato la pagina di pagamento (risposta ' . $status . ').');
        }
        return $page;
    }

    /**
     * @param array<string,mixed> $body
     * @return array{int,string}
     */
    private static function request(string $url, array $body, string $key): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
                'Api-Version-Date: ' . self::API_VERSION,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 15,
        ]);
        $answer = curl_exec($curl);
        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), is_string($answer) ? $answer : ''];
    }
}

/** Gli avvisi di Whop: controllo della firma e cosa cambia per chi ha pagato. */
final class WhopNotice
{
    /** Avvisi più vecchi (o più nuovi) di cinque minuti vengono rifiutati: potrebbero essere copie. */
    private const TOLERANCE = 300;

    /**
     * Firma "Standard Webhooks": HMAC-SHA256 di "id.orario.corpo", in base64. La chiave è tutto il segreto ws_...
     * così com'è. L'intestazione può contenere più firme separate da spazi.
     */
    public static function isAuthentic(string $secret, string $id, string $timestamp, string $signatures, string $body, int $now): bool
    {
        if ($secret === '' || $id === '' || preg_match('/^\d{1,12}$/D', $timestamp) !== 1 || abs($now - (int) $timestamp) > self::TOLERANCE) {
            return false;
        }
        $expected = 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $secret, true));
        $authentic = false;
        foreach (explode(' ', $signatures) as $signature) {
            $authentic = hash_equals($expected, trim($signature)) || $authentic;
        }
        return $authentic;
    }

    /**
     * Applica un avviso già controllato.
     *
     * @param array<string,mixed> $event
     * @param array<string,float> $prices le varianti di Whop che danno il Pro, con il loro prezzo
     * @return string cosa è stato fatto: given, taken, returned oppure ignored
     */
    public static function apply(Accounts $accounts, array $event, array $prices, int $now): string
    {
        $type = $event['type'] ?? '';
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        if ($type === 'payment.succeeded') {
            return self::paid($accounts, $data, $prices, $now);
        }
        // Il pagamento arriva intero o come solo codice: dipende dalla versione scelta per il webhook.
        $payment = $data['payment']['id'] ?? $data['payment_id'] ?? '';
        if (!is_string($payment) || $payment === '') {
            return 'ignored';
        }
        if ($type === 'refund.created' || $type === 'refund.updated') {
            return ($data['status'] ?? '') === 'succeeded' && self::isWhole($data, $accounts->pricePaid($payment)) && $accounts->refund($payment, $now) ? 'taken' : 'ignored';
        }
        if ($type === 'dispute.created') {
            return ($data['inquiry'] ?? false) !== true && $accounts->takeProByPayment($payment) ? 'taken' : 'ignored';
        }
        if ($type === 'dispute.updated') {
            return ($data['status'] ?? '') === 'won' && $accounts->returnProByPayment($payment, $now) ? 'returned' : 'ignored';
        }
        return 'ignored';
    }

    /**
     * Un rimborso parziale lascia il Pro. Vale come intero da nove decimi del prezzo in su: l'importo può essere
     * convertito in un'altra valuta.
     *
     * @param array<string,mixed> $refund
     * @param float|null $price quanto risulta pagato: nell'avviso il totale non c'è sempre
     */
    private static function isWhole(array $refund, ?float $price): bool
    {
        $amount = self::amount($refund['amount'] ?? null);
        $paid = self::amount($refund['payment']['total'] ?? null) ?? $price ?? ProOffer::LAUNCH;
        return $amount === null || $amount >= $paid * 0.9;
    }

    /** Un importo di Whop: un numero oppure {"amount": "9.99", "currency": "eur"}, secondo la versione delle API. */
    private static function amount(mixed $value): ?float
    {
        $value = is_array($value) ? ($value['amount'] ?? null) : $value;
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,float> $prices
     */
    private static function paid(Accounts $accounts, array $data, array $prices, int $now): string
    {
        $payment = $data['id'] ?? '';
        $variant = is_string($data['variant_id'] ?? null) ? $data['variant_id'] : '';
        $userId = $data['metadata']['cites_user'] ?? null;
        $user = is_numeric($userId) ? $accounts->userById((int) $userId) : null;
        $email = $user['email'] ?? null;
        if ($email === null) {
            // Comprato direttamente su Whop, oppure l'account è stato cancellato nel frattempo: vale l'email del pagamento.
            $isOurs = $userId !== null || isset($prices[$variant]);
            $buyer = $data['customer_email'] ?? $data['user']['email'] ?? '';
            $email = $isOurs && is_string($buyer) ? Accounts::normalizeEmail($buyer) : null;
        }
        if ($email === null || !is_string($payment) || $payment === '') {
            return 'ignored';
        }
        $isEuro = strtolower((string) ($data['currency'] ?? 'eur')) === 'eur';
        $price = ($isEuro ? self::amount($data['total'] ?? null) : null) ?? $prices[$variant] ?? null;
        $paidAt = is_string($data['paid_at'] ?? null) ? strtotime($data['paid_at']) : false;
        $lang = ($data['metadata']['cites_lang'] ?? '') === 'en' ? 'en' : 'it';
        return $accounts->buy($payment, $email, $price, $lang, min($paidAt ?: $now, $now), $now) ? 'given' : 'ignored';
    }
}
