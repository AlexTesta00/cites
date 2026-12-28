<?php

declare(strict_types=1);

/*
 * Le email che accompagnano una vendita: la conferma del contratto e la ricevuta di un recesso, che la legge vuole su un
 * supporto da conservare (Codice del consumo, artt. 51 e 54-bis), e l'avviso di rimborso a chi gestisce il sito.
 */

require_once __DIR__ . '/Mail.php';
require_once __DIR__ . '/session.php';

final class PurchaseMail
{
    private const WEEKDAYS = ['lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato', 'domenica'];
    private const MONTHS = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

    /**
     * @param array<string,mixed> $letter riga di Accounts::nextLetter()
     * @param string $seller nome, indirizzo e telefono di chi vende
     * @return array{subject:string,text:string,html:string}
     */
    public static function compose(array $letter, string $seller): array
    {
        return match ($letter['kind']) {
            'bought' => self::bought($letter, $seller),
            'withdrawn' => self::withdrawn($letter, $seller),
            'refund' => self::refund($letter),
        };
    }

    /** "29 dicembre 2026", in Italia. */
    public static function day(int $time, string $lang): string
    {
        $date = self::local($time);
        return $lang === 'en' ? $date->format('j F Y') : $date->format('j') . ' ' . self::MONTHS[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
    }

    /** L'ultimo giorno utile a partire da quello indicato, con il nome del giorno: "martedì 12 gennaio 2027". */
    public static function deadline(int $from, string $lang): string
    {
        $last = ProOffer::lastDay($from);
        $date = self::local($last);
        return ($lang === 'en' ? $date->format('l') : self::WEEKDAYS[(int) $date->format('N') - 1]) . ' ' . self::day($last, $lang);
    }

    /**
     * La conferma contiene anche tutte le condizioni: un link non basta, perché quella pagina può cambiare.
     *
     * @param array<string,mixed> $letter
     * @return array{subject:string,text:string,html:string}
     */
    private static function bought(array $letter, string $seller): array
    {
        $lang = (string) $letter['lang'];
        $bought = (int) $letter['bought_at'];
        $parts = [
            translate($lang, 'mail.bought.thanks'),
            array_filter([
                translate($lang, 'mail.what') => translate($lang, 'mail.what.text'),
                translate($lang, 'mail.price') => $letter['price'] === null ? '' : translate($lang, 'mail.price.text', ['price' => ProOffer::price((float) $letter['price'], $lang)]),
                translate($lang, 'mail.day') => self::day($bought, $lang),
                translate($lang, 'mail.number') => (string) $letter['payment'],
                translate($lang, 'mail.account') => (string) $letter['email'],
            ]),
            translate($lang, 'mail.bought.withdraw', ['day' => self::deadline($bought, $lang)]),
            '# ' . translate($lang, 'terms.title'),
        ];
        foreach (ProOffer::TERMS as $section) {
            $parts[] = '# ' . translate($lang, "terms.$section.title");
            array_push($parts, ...explode("\n", translate($lang, "terms.$section.text", ['seller' => $seller])));
        }
        return Letter::compose(translate($lang, 'mail.bought.subject'), $lang, $parts);
    }

    /**
     * @param array<string,mixed> $letter
     * @return array{subject:string,text:string,html:string}
     */
    private static function withdrawn(array $letter, string $seller): array
    {
        $lang = (string) $letter['lang'];
        $at = (int) $letter['withdrawn_at'];
        return Letter::compose(translate($lang, 'mail.withdrawn.subject'), $lang, [
            translate($lang, 'mail.withdrawn.intro'),
            array_filter([
                translate($lang, 'mail.withdrawn.who') => (string) $letter['name'],
                translate($lang, 'mail.withdrawn.contract') => translate($lang, 'mail.withdrawn.contract.text', ['payment' => $letter['payment'], 'day' => self::day((int) $letter['bought_at'], $lang)]),
                translate($lang, 'mail.account') => (string) $letter['email'],
                translate($lang, 'mail.withdrawn.received') => translate($lang, 'mail.withdrawn.received.text', ['day' => self::day($at, $lang), 'time' => self::local($at)->format('H:i')]),
                translate($lang, 'mail.withdrawn.amount') => $letter['price'] === null ? '' : ProOffer::price((float) $letter['price'], $lang),
            ]),
            translate($lang, 'mail.withdrawn.refund', ['day' => self::deadline($at, $lang)]),
            translate($lang, 'terms.seller.text', ['seller' => $seller]),
        ]);
    }

    /**
     * A chi gestisce il sito, quindi solo in italiano.
     *
     * @param array<string,mixed> $letter
     * @return array{subject:string,text:string,html:string}
     */
    private static function refund(array $letter): array
    {
        $at = (int) $letter['withdrawn_at'];
        return Letter::compose('Cites Pro: un recesso da rimborsare', 'it', [
            'Una persona ci ha ripensato: il suo Pro è già spento. Rimborsa tutto da Whop: apri il pagamento e scegli il rimborso.',
            array_filter([
                'Pagamento' => (string) $letter['payment'],
                'Da rimborsare' => $letter['price'] === null ? '' : ProOffer::price((float) $letter['price'], 'it'),
                'Entro' => self::deadline($at, 'it'),
                'Chi recede' => (string) $letter['name'],
                'Account' => (string) ($letter['email'] ?? 'eliminato'),
                'Recesso ricevuto' => self::day($at, 'it') . ' alle ' . self::local($at)->format('H:i'),
            ]),
            'Finché il rimborso non arriva lo trovi anche nella pagina Gestione. Quando Whop lo conferma sparisce da solo.',
        ]);
    }

    private static function local(int $time): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $time))->setTimezone(new DateTimeZone('Europe/Rome'));
    }
}

/**
 * Manda le email rimaste in sospeso sugli acquisti. Si passa di qui dopo ogni avviso di Whop, ogni accesso, ogni recesso e
 * da /gestione: se una non parte, la prossima occasione riprova. Non lancia mai errori: li annota.
 */
function send_letters(int $now): void
{
    $settings = Settings::current();
    $mailer = new Mailer($settings->mail, $settings->dir);
    if (!$mailer->isReady()) {
        return;
    }
    try {
        while (($letter = accounts()->nextLetter($now)) !== null) {
            $to = $letter['kind'] === 'refund' ? $settings->owners[0] ?? CITES_EMAIL : (string) $letter['email'];
            try {
                $mailer->send($to, PurchaseMail::compose($letter, $settings->seller()));
                accounts()->letterSent((int) $letter['id'], $now);
            } catch (MailException $error) {
                $settings->report('email su un acquisto non mandata: ' . $error->getMessage());
            }
        }
    } catch (Throwable $error) {
        $settings->report('email sugli acquisti: ' . $error->getMessage());
    }
}
