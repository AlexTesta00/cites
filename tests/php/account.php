<?php

declare(strict_types=1);

/*
 * Account: codici, limiti, sessioni, Pro, posta, avvisi di Whop e recesso. Incluso da run.php, che fornisce $check.
 */

require_once __DIR__ . '/../../public/includes/session.php';
require_once __DIR__ . '/../../public/includes/PurchaseMail.php';

/** Una risposta HTTP finta per WhopCheckout. */
$fakePost = static function (int $status, array $answer, ?array &$sent) : Closure {
    return static function (string $url, array $body, string $key) use ($status, $answer, &$sent): array {
        $sent = ['url' => $url, 'body' => $body, 'key' => $key];
        return [$status, (string) json_encode($answer)];
    };
};

echo 'Email' . PHP_EOL;
$check('maiuscole e spazi non contano', Accounts::normalizeEmail('  Anna.Rossi@Example.COM ') === 'anna.rossi@example.com');
$check('accetta il segno +', Accounts::normalizeEmail('anna+cites@example.com') === 'anna+cites@example.com');
$check('dominio con accenti', Accounts::normalizeEmail('ciao@perché.it') === 'ciao@xn--perch-fsa.it');
foreach (['', 'anna', 'anna@', '@example.com', 'anna@example', 'anna@exa mple.com', "anna@example.com\r\nBcc: tutti@example.com", '"a b"@example.com', 'anna@example..com', str_repeat('a', 65) . '@example.com'] as $wrong) {
    $check('respinge ' . json_encode($wrong), Accounts::normalizeEmail($wrong) === null);
}

echo 'Codici' . PHP_EOL;
$now = 1_800_000_000;
$net = '203.0.113.7';
$db = new Accounts(':memory:');
$first = $db->newCode('anna@example.com', $net, 90, $now);
$check('sei cifre', $first['status'] === 'ok' && preg_match('/^\d{6}$/D', $first['code']) === 1);
$wait = $db->newCode('anna@example.com', $net, 90, $now + 10);
$check('subito dopo bisogna aspettare', $wait === ['status' => 'wait', 'seconds' => Accounts::RESEND_SECONDS - 10]);
$wrong = $first['code'] === '000000' ? '111111' : '000000';
$check('codice sbagliato: dice quanti tentativi restano', $db->checkCode('anna@example.com', $wrong, $now + 20) === ['status' => 'wrong', 'left' => 4]);
$check('il codice vale solo per la sua email', $db->checkCode('bruno@example.com', $first['code'], $now + 20) === ['status' => 'expired']);
$enter = $db->checkCode('anna@example.com', $first['code'], $now + 30);
$check('codice giusto: nasce l’account, senza Pro', $enter['status'] === 'ok' && $enter['user']['email'] === 'anna@example.com' && (int) $enter['user']['pro'] === 0 && (int) $enter['user']['joined_at'] === $now + 30);
$check('un codice vale una volta sola', $db->checkCode('anna@example.com', $first['code'], $now + 31) === ['status' => 'expired']);

$second = $db->newCode('anna@example.com', $net, 90, $now + 100);
$check('scade dopo mezz’ora', Accounts::CODE_MINUTES === 30 && $db->checkCode('anna@example.com', $second['code'], $now + 100 + 1801) === ['status' => 'expired']);
$third = $db->newCode('anna@example.com', $net, 90, $now + 800);
$fourth = $db->newCode('anna@example.com', $net, 90, $now + 860);
$check('il codice nuovo sostituisce il vecchio', $third['code'] === $fourth['code'] || $db->checkCode('anna@example.com', $third['code'], $now + 861)['status'] === 'wrong');
$again = $db->checkCode('anna@example.com', $fourth['code'], $now + 862);
$check('chi torna ritrova lo stesso account', $again['status'] === 'ok' && $again['user']['id'] === $enter['user']['id'] && (int) $again['user']['joined_at'] === $now + 30);

$fifth = $db->newCode('anna@example.com', $net, 90, $now + 1000);
$wrong = $fifth['code'] === '000000' ? '111111' : '000000';
for ($i = 0; $i < Accounts::MAX_ATTEMPTS; $i++) {
    $last = $db->checkCode('anna@example.com', $wrong, $now + 1001);
}
$check('dopo cinque errori nemmeno il codice giusto vale', $last === ['status' => 'expired'] && $db->checkCode('anna@example.com', $fifth['code'], $now + 1002) === ['status' => 'expired']);

echo 'La stessa casella scritta in altri modi' . PHP_EOL;
$check('per Gmail punti, + e googlemail.com non contano', array_unique(array_map(Accounts::mailbox(...), ['mariorossi@gmail.com', 'mario.rossi@gmail.com', 'm.a.r.i.o.rossi+cites@googlemail.com'])) === ['mariorossi@gmail.com']);
$check('per gli altri sì', Accounts::mailbox('mario.rossi+a@libero.it') === 'mario.rossi+a@libero.it' && Accounts::mailbox('mario.rossi@gmail.com.esempio.it') === 'mario.rossi@gmail.com.esempio.it' && Accounts::mailbox('') === '');
$db = new Accounts(':memory:');
$db->givePro('mariorossi@gmail.com', 'gift', null, $now);
$code = $db->newCode('mario.rossi@gmail.com', $net, 90, $now);
$check('i limiti valgono per la casella', $db->newCode('ma.riorossi+2@gmail.com', $net, 90, $now + 10)['status'] === 'wait');
$mario = $db->checkCode('mario.rossi@gmail.com', $code['code'], $now + 1700);
$check('trova il Pro che gli era stato dato senza punti', $mario['status'] === 'ok' && (int) $mario['user']['pro'] === 1 && $mario['user']['email'] === 'mario.rossi@gmail.com' && $db->totals() === ['joined' => 1, 'pro' => 1, 'bought' => 0]);
$again = $db->checkCode('mariorossi@gmail.com', $db->newCode('m.ariorossi@gmail.com', $net, 90, $now + 2000)['code'], $now + 2010);
$check('e ritrova lo stesso account', $again['status'] === 'ok' && $again['user']['id'] === $mario['user']['id'] && $db->totals()['joined'] === 1);
$db->takePro('m.a.r.i.o.r.o.s.s.i@gmail.com');
$check('anche per togliere il Pro', (int) $db->userByEmail('mario.rossi@gmail.com')['pro'] === 0);
$db->deleteUser((int) $again['user']['id']);
$check('cancellandosi sparisce del tutto', $db->userByEmail('mariorossi@gmail.com') === null && $db->newCode('mario.rossi@gmail.com', $net, 90, $now + 2020)['status'] === 'ok');

echo 'Archivio della prima versione' . PHP_EOL;
$file = sys_get_temp_dir() . '/cites-archivio-' . bin2hex(random_bytes(4)) . '.sqlite';
$old = new PDO('sqlite:' . $file);
$old->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE, joined_at INTEGER, seen_at INTEGER, pro INTEGER NOT NULL DEFAULT 0, pro_source TEXT, pro_at INTEGER, payment TEXT);
    CREATE INDEX users_payment ON users (payment);
    CREATE TABLE codes (email TEXT PRIMARY KEY, salt TEXT NOT NULL, hash TEXT NOT NULL, sent_at INTEGER NOT NULL, expires_at INTEGER NOT NULL, attempts INTEGER NOT NULL);
    CREATE TABLE sessions (hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE, seen_at INTEGER NOT NULL, expires_at INTEGER NOT NULL);
    CREATE INDEX sessions_user ON sessions (user_id);
    CREATE TABLE sends (day TEXT NOT NULL, name TEXT NOT NULL, n INTEGER NOT NULL, PRIMARY KEY (day, name));
    CREATE TABLE day_keys (day TEXT PRIMARY KEY, secret TEXT NOT NULL);
    CREATE TABLE notices (id TEXT PRIMARY KEY, at INTEGER NOT NULL);
    PRAGMA user_version = 1;');
$tokens = [str_repeat('m', 43), str_repeat('a', 43)];
$old->exec("INSERT INTO users (id, email, joined_at, seen_at, pro, pro_source, pro_at) VALUES (1, 'mario.rossi@gmail.com', 100, 100, 0, NULL, NULL), (2, 'anna@example.com', 150, 150, 0, NULL, NULL), (3, 'mariorossi@gmail.com', NULL, NULL, 1, 'gift', 200)");
$old->exec("INSERT INTO sessions VALUES ('" . hash('sha256', $tokens[0]) . "', 1, $now, " . ($now + 9999) . "), ('" . hash('sha256', $tokens[1]) . "', 2, $now, " . ($now + 9999) . ')');
$old->exec("INSERT INTO codes VALUES ('anna@example.com', 'sale', '" . hash_hmac('sha256', '042917', 'saleanna@example.com') . "', $now, " . ($now + 600) . ', 0)');
unset($old);
$db = new Accounts($file);
$check('due account per la stessa casella diventano uno, con il Pro e la prima data', $db->totals() === ['joined' => 2, 'pro' => 1, 'bought' => 0] && (int) $db->userByEmail('mario.rossi@gmail.com')['id'] === 3 && (int) $db->userByEmail('mario.rossi@gmail.com')['joined_at'] === 100);
$check('chi era dentro resta dentro', (int) $db->session($tokens[0], $now + 1)['user']['id'] === 3 && (int) $db->session($tokens[1], $now + 1)['user']['id'] === 2);
$check('un codice già mandato vale ancora', $db->checkCode('anna@example.com', '042917', $now + 5)['status'] === 'ok');
unset($db);
$db = new Accounts($file);
$check('riaprendolo non cambia più niente', $db->totals() === ['joined' => 2, 'pro' => 1, 'bought' => 0] && (int) (new PDO('sqlite:' . $file))->query('PRAGMA user_version')->fetchColumn() === 3);
unset($db);
$old = new PDO('sqlite:' . $file);
$old->exec('DROP TABLE letters; DROP TABLE purchases; PRAGMA user_version = 2;');
unset($old);
$db = new Accounts($file);
$check('dalla seconda versione si aggiungono gli acquisti e il resto non cambia', $db->totals() === ['joined' => 2, 'pro' => 1, 'bought' => 0] && $db->session($tokens[0], $now + 2) !== null && $db->toRefund() === [] && $db->buy('pay_1', 'anna@example.com', 9.99, 'it', $now, $now));
unset($db);
unlink($file);

echo 'Limiti agli invii' . PHP_EOL;
$db = new Accounts(':memory:');
$results = [];
for ($i = 0; $i < Accounts::DAILY_PER_EMAIL + 1; $i++) {
    $results[] = $db->newCode('anna@example.com', $net, 1000, $now + $i * 60)['status'];
}
$check('otto codici al giorno per la stessa email', array_count_values($results) === ['ok' => Accounts::DAILY_PER_EMAIL, 'too_many' => 1]);
$check('il giorno dopo si riparte', $db->newCode('anna@example.com', $net, 1000, $now + 86400)['status'] === 'ok');

$db = new Accounts(':memory:');
$results = [];
for ($i = 0; $i < 25; $i++) {
    $results[] = $db->newCode("persona$i@example.com", $net, 90, $now)['status'];
}
$check('una rete sola non finisce le email di tutti', array_count_values($results) === ['ok' => 22, 'too_many' => 3]);
$check('da un’altra rete si entra ancora', $db->newCode('carla@example.com', '198.51.100.4', 90, $now)['status'] === 'ok');

$db = new Accounts(':memory:');
$results = [];
for ($i = 0; $i < 8; $i++) {
    $results[] = $db->newCode("persona$i@example.com", "198.51.100.$i", 5, $now)['status'];
}
$check('mai più email di quante ne manda la casella', array_count_values($results) === ['ok' => 5, 'full' => 3]);
$db->cancelCode('persona0@example.com', '198.51.100.0', $now);
$check('un invio non riuscito non conta', $db->newCode('persona0@example.com', '198.51.100.0', 5, $now)['status'] === 'ok');

echo 'Sessioni' . PHP_EOL;
$db = new Accounts(':memory:');
$anna = $db->checkCode('anna@example.com', $db->newCode('anna@example.com', $net, 90, $now)['code'], $now)['user'];
$token = $db->openSession((int) $anna['id'], $now);
$session = $db->session($token, $now + 60);
$check('il gettone riporta all’account', $session !== null && $session['user']['id'] === $anna['id'] && !$session['renewed']);
$check('un gettone inventato non vale', $db->session(str_repeat('A', 43), $now) === null && $db->session("' OR 1=1 --", $now) === null && $db->session('', $now) === null);
$check('usandola la scadenza si sposta', $db->session($token, $now + 2 * 86400)['renewed'] === true && $db->session($token, $now + 181 * 86400) !== null);
$check('senza usarla scade', $db->session($token, $now + 181 * 86400 + (Accounts::SESSION_DAYS + 1) * 86400) === null);
$token = $db->openSession((int) $anna['id'], $now);
$db->closeSession($token);
$check('uscendo non vale più', $db->session($token, $now + 1) === null);
$token = $db->openSession((int) $anna['id'], $now);
$db->deleteUser((int) $anna['id']);
$check('cancellato l’account non resta niente', $db->session($token, $now + 1) === null && $db->userByEmail('anna@example.com') === null && $db->totals() === ['joined' => 0, 'pro' => 0, 'bought' => 0]);
$bruno = $db->checkCode('bruno@example.com', $db->newCode('bruno@example.com', $net, 90, $now)['code'], $now)['user'];
$check('il numero di chi si cancella non passa a un altro', (int) $bruno['id'] > (int) $anna['id']);

echo 'Pro' . PHP_EOL;
$db->givePro('carla@example.com', 'gift', null, $now);
$check('si può dare a chi non è mai entrato', (int) $db->userByEmail('carla@example.com')['pro'] === 1 && $db->totals() === ['joined' => 1, 'pro' => 1, 'bought' => 0]);
$carla = $db->checkCode('carla@example.com', $db->newCode('carla@example.com', $net, 90, $now)['code'], $now)['user'];
$check('lo trova al primo accesso', (int) $carla['pro'] === 1 && $db->totals()['joined'] === 2);
$db->takePro('carla@example.com');
$check('tolto il Pro l’account resta', (int) $db->userByEmail('carla@example.com')['pro'] === 0);
$db->givePro('dario@example.com', 'gift', null, $now);
$db->takePro('dario@example.com');
$check('di chi non era mai entrato non resta niente', $db->userByEmail('dario@example.com') === null);
$db->givePro('bruno@example.com', 'gift', null, $now + 5);
$check('l’elenco va dal più recente', array_column($db->proUsers(), 'email') === ['bruno@example.com'] && array_column($db->latestFree(10), 'email') === ['carla@example.com']);

echo 'Prezzo' . PHP_EOL;
$launch = strtotime('2026-12-29T12:00:00+01:00');
$check('lancio per i primi cento', ProOffer::isLaunch(99, $launch) && !ProOffer::isLaunch(100, $launch));
$check('lancio fino al 31 gennaio compreso', ProOffer::isLaunch(0, strtotime('2027-01-31T23:59:59+01:00')) && !ProOffer::isLaunch(0, strtotime('2027-02-01T00:00:00+01:00')));
$check('scritto come si usa nelle due lingue', ProOffer::price(ProOffer::LAUNCH, 'it') === "9,99\u{00A0}€" && ProOffer::price(ProOffer::FULL, 'en') === '€14.99');

echo 'Impostazioni' . PHP_EOL;
$empty = Settings::from([], '/niente');
$check('senza config.ini niente posta, proprietario o acquisto', $empty->mail['transport'] === 'off' && !$empty->canSell() && !$empty->isOwner(''));
$check('così la posta non è pronta', !(new Mailer($empty->mail, '/niente'))->isReady());
$whop = ['enabled' => 'si', 'seller' => 'Via Prova 1, 00100 Roma, tel. 06 000000', 'api_key' => 'chiave', 'webhook_secret' => 'ws_prova', 'launch_variant' => 'plan_lancio', 'full_variant' => 'plan_pieno'];
$full = Settings::from(['owners' => ' Capo@Example.com, non valida, due@example.com', 'whop' => $whop], '/niente');
$check('riconosce il proprietario', $full->owners === ['capo@example.com', 'due@example.com'] && $full->isOwner('capo@example.com'));
$gmail = Settings::from(['owners' => 'mario.rossi@gmail.com'], '/niente');
$check('anche se scrive il suo Gmail senza punti', $gmail->isOwner('mariorossi@gmail.com') && $gmail->isOwner('mario.rossi@gmail.com') && !$gmail->isOwner('mario.rosso@gmail.com') && !$gmail->isOwner('mariorossi@example.com'));
$check('acquisto aperto solo se acceso e completo', $full->canSell() && !Settings::from(['whop' => ['enabled' => 'no'] + $whop], '/')->canSell() && !Settings::from(['whop' => ['webhook_secret' => ''] + $whop], '/')->canSell());
$check('senza indirizzo e telefono di chi vende resta chiuso', Settings::from(['whop' => ['seller' => ''] + $whop], '/')->missingToSell() === ['seller'] && $full->seller() === 'Alex Testa, Via Prova 1, 00100 Roma, tel. 06 000000' && $empty->seller() === 'Alex Testa');
$folder = sys_get_temp_dir() . '/cites-config-' . bin2hex(random_bytes(4));
mkdir($folder);
$odd = 'a;b#c$d{e}f!g&h|i"j\'k(l)=m\\n%o';
file_put_contents($folder . '/config.ini', "\xEF\xBB\xBF; commento\r\nowners = \"capo@example.com\"\r\n[mail]\r\nuser = \"info@example.com\"\r\npassword = \"$odd\"\r\n");
$written = Settings::load($folder);
$check('legge il file compilato a mano, password strane comprese', $written->owners === ['capo@example.com'] && $written->mail['password'] === $odd && $written->mail['transport'] === 'smtp' && $written->mail['from'] === 'info@example.com' && $written->mail['port'] === 465);
file_put_contents($folder . '/config.ini', "owners = \"capo@example.com\"\n[mail\npassword = \"abc\"\n");
$check('scritto male non spegne il sito', Settings::load($folder)->mail['transport'] === 'off');
$written->report("prova per anna@example.com\nseconda riga");
$check('i problemi si leggono in un file, senza indirizzi email', preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d prova per … seconda riga\R$/uD', (string) file_get_contents($folder . '/errori.log')) === 1);
array_map(unlink(...), glob($folder . '/*'));
rmdir($folder);

echo 'Whop: pagamento' . PHP_EOL;
$sent = null;
$page = (new WhopCheckout($full->whop, $fakePost(200, ['purchase_url' => 'https://whop.com/checkout/plan_lancio?session=ch_1'], $sent)))->create(7, 'plan_lancio', 'https://cites.alextesta.space/crea?pro=ok', 'it');
$check('crea la pagina di pagamento', $page === 'https://whop.com/checkout/plan_lancio?session=ch_1');
$check('manda variante, ritorno, account e lingua', $sent === ['url' => 'https://api.whop.com/api/v1/checkout_configurations', 'body' => ['variant_id' => 'plan_lancio', 'redirect_url' => 'https://cites.alextesta.space/crea?pro=ok', 'metadata' => ['cites_user' => '7', 'cites_lang' => 'it']], 'key' => 'chiave']);
$sandbox = Settings::from(['whop' => ['sandbox' => 'si', 'account_id' => 'biz_1'] + $whop], '/')->whop;
$page = (new WhopCheckout($sandbox, $fakePost(200, ['purchase_url' => '/checkout/plan_pieno'], $sent)))->create(7, 'plan_pieno', 'https://cites.alextesta.space/en/create?pro=ok', 'en');
$check('ambiente di prova', $page === 'https://sandbox.whop.com/checkout/plan_pieno' && str_starts_with($sent['url'], 'https://sandbox-api.whop.com/') && $sent['body']['account_id'] === 'biz_1' && $sent['body']['metadata']['cites_lang'] === 'en');
foreach ([[401, ['error' => ['message' => 'no']]], [200, ['purchase_url' => 'https://esempio.it/whop.com/']], [200, []]] as [$status, $answer]) {
    try {
        (new WhopCheckout($full->whop, $fakePost($status, $answer, $sent)))->create(7, 'plan_pieno', '', 'it');
        $check('risposta non valida respinta', false);
    } catch (RuntimeException $error) {
        $check('risposta non valida respinta', !str_contains($error->getMessage(), 'chiave'));
    }
}

echo 'Whop: firma degli avvisi' . PHP_EOL;
// Esempio pubblicato nella documentazione di Whop.
$secret = 'ws_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
$id = 'msg_bQPHmO2eBnHYtWWuxAN9K3Xd';
$body = '{"id":"msg_bQPHmO2eBnHYtWWuxAN9K3Xd","type":"payment.succeeded","api_version":"v1"}';
$signature = 'v1,046B11XXOpx7zrQSTM+XYW8FwYZ+NqHCuvMDAF5Wr/A=';
$check('l’esempio di Whop è valido', WhopNotice::isAuthentic($secret, $id, '1786381404', $signature, $body, 1786381404 + 60));
$check('anche tra più firme', WhopNotice::isAuthentic($secret, $id, '1786381404', 'v1,AAAA ' . $signature, $body, 1786381404));
$check('un corpo cambiato no', !WhopNotice::isAuthentic($secret, $id, '1786381404', $signature, $body . ' ', 1786381404));
$check('un avviso vecchio no', !WhopNotice::isAuthentic($secret, $id, '1786381404', $signature, $body, 1786381404 + 301));
$check('senza segreto nelle impostazioni no', !WhopNotice::isAuthentic('', $id, '1786381404', 'v1,' . base64_encode(hash_hmac('sha256', $id . '.1786381404.' . $body, '', true)), $body, 1786381404));

echo 'Whop: cosa cambia' . PHP_EOL;
$db = new Accounts(':memory:');
$anna = $db->checkCode('anna@example.com', $db->newCode('anna@example.com', $net, 90, $now)['code'], $now)['user'];
$variants = ['plan_lancio' => ProOffer::LAUNCH, 'plan_pieno' => ProOffer::FULL];
$isPro = static fn (string $email): bool => (int) ($db->userByEmail($email)['pro'] ?? 0) === 1;
$paid = static fn (string $payment): array => ['type' => 'payment.succeeded', 'data' => ['id' => $payment, 'variant_id' => 'plan_lancio', 'customer_email' => 'altra@example.com', 'metadata' => ['cites_user' => (string) $anna['id']]]];
$check('il pagamento accende il Pro sull’account che ha comprato', WhopNotice::apply($db, $paid('pay_1'), $variants, $now) === 'given' && $isPro('anna@example.com') && $db->userByEmail('altra@example.com') === null && $db->totals()['bought'] === 1);
$refund = static fn (string $status, float $amount, string $payment = 'pay_1'): array => ['type' => 'refund.updated', 'data' => ['status' => $status, 'amount' => $amount, 'payment' => ['id' => $payment, 'total' => 9.99]]];
$check('rimborso in corso o parziale: il Pro resta', WhopNotice::apply($db, $refund('pending', 9.99), $variants, $now) === 'ignored' && WhopNotice::apply($db, $refund('succeeded', 3), $variants, $now) === 'ignored' && $isPro('anna@example.com'));
$check('rimborso intero: il Pro finisce', WhopNotice::apply($db, $refund('succeeded', 9.99), $variants, $now) === 'taken' && !$isPro('anna@example.com'));
$check('l’avviso di quel pagamento, se torna, non lo riaccende', WhopNotice::apply($db, $paid('pay_1'), $variants, $now) === 'ignored' && !$isPro('anna@example.com'));
WhopNotice::apply($db, $paid('pay_1b'), $variants, $now);
// Dalle versioni più recenti il rimborso porta solo il codice del pagamento, e gli importi sono oggetti.
$native = static fn (string $amount): array => ['type' => 'refund.created', 'data' => ['status' => 'succeeded', 'payment_id' => 'pay_1b', 'amount' => ['amount' => $amount, 'currency' => 'eur', 'decimals' => 2]]];
$check('rimborso nel formato nuovo, parziale: il Pro resta', WhopNotice::apply($db, $native('3.00'), $variants, $now) === 'ignored' && $isPro('anna@example.com'));
$check('rimborso nel formato nuovo, intero: il Pro finisce', WhopNotice::apply($db, $native('9.99'), $variants, $now) === 'taken' && !$isPro('anna@example.com'));
WhopNotice::apply($db, $paid('pay_1c'), $variants, $now);
$dispute = ['type' => 'dispute.created', 'data' => ['inquiry' => false, 'status' => 'needs_response', 'payment' => ['id' => 'pay_1c']]];
$check('una richiesta di informazioni non toglie il Pro', WhopNotice::apply($db, ['type' => 'dispute.created', 'data' => ['inquiry' => true, 'payment' => ['id' => 'pay_1c']]], $variants, $now) === 'ignored' && $isPro('anna@example.com'));
$check('una contestazione sì', WhopNotice::apply($db, $dispute, $variants, $now) === 'taken' && !$isPro('anna@example.com'));
$check('se viene vinta il Pro torna', WhopNotice::apply($db, ['type' => 'dispute.updated', 'data' => ['status' => 'won', 'payment' => ['id' => 'pay_1c']]], $variants, $now) === 'returned' && $isPro('anna@example.com'));
$direct = ['type' => 'payment.succeeded', 'data' => ['id' => 'pay_2', 'variant_id' => 'plan_pieno', 'customer_email' => 'Bruno@Example.com', 'metadata' => null]];
$check('chi compra direttamente su Whop ha il Pro sulla sua email', WhopNotice::apply($db, $direct, $variants, $now) === 'given' && $isPro('bruno@example.com') && $db->pricePaid('pay_2') === ProOffer::FULL);
$partial = ['type' => 'refund.created', 'data' => ['status' => 'succeeded', 'payment_id' => 'pay_2', 'amount' => ['amount' => '9.99', 'currency' => 'eur', 'decimals' => 2]]];
$check('un rimborso si confronta con quello che è stato pagato davvero', WhopNotice::apply($db, $partial, $variants, $now) === 'ignored' && $isPro('bruno@example.com'));
$other = ['type' => 'payment.succeeded', 'data' => ['id' => 'pay_3', 'variant_id' => 'plan_altro', 'customer_email' => 'carla@example.com', 'metadata' => null]];
$check('un altro prodotto venduto su Whop non dà niente', WhopNotice::apply($db, $other, $variants, $now) === 'ignored' && !$isPro('carla@example.com'));
$check('un avviso sconosciuto o vuoto non fa danni', WhopNotice::apply($db, [], $variants, $now) === 'ignored' && WhopNotice::apply($db, ['type' => 'payout.created', 'data' => ['id' => 'x']], $variants, $now) === 'ignored');
$db->givePro('dario@example.com', 'gift', null, $now);
$check('il Pro regalato non dipende dai pagamenti', !$db->takeProByPayment('') && $isPro('dario@example.com'));
$count = 0;
$work = static function () use (&$count): void {
    $count++;
};
$check('un avviso ripetuto vale una volta', $db->once('msg_1', $now, $work) && !$db->once('msg_1', $now + 5, $work) && $count === 1);
try {
    $db->once('msg_2', $now, static fn () => throw new RuntimeException('prova'));
} catch (RuntimeException) {
}
$check('se qualcosa va storto si può riprovare', $db->once('msg_2', $now, $work) && $count === 2);

echo 'Recesso' . PHP_EOL;
$rome = static fn (string $when): int => (new DateTimeImmutable($when, new DateTimeZone('Europe/Rome')))->getTimestamp();
$check('quattordici giorni, senza contare quello dell’acquisto', ProOffer::lastDay($rome('2026-12-29 00:05')) === $rome('2027-01-12 23:59:59') && ProOffer::lastDay($rome('2026-12-29 23:55')) === $rome('2027-01-12 23:59:59'));
$check('se finiscono di sabato o domenica si arriva a lunedì', ProOffer::lastDay($rome('2027-01-02 12:00')) === $rome('2027-01-18 23:59:59') && ProOffer::lastDay($rome('2027-01-03 12:00')) === $rome('2027-01-18 23:59:59'));
$check('l’ora legale non sposta il giorno', ProOffer::lastDay($rome('2027-03-16 23:30')) === $rome('2027-03-30 23:59:59'));

$db = new Accounts(':memory:');
$anna = $db->checkCode('anna@example.com', $db->newCode('anna@example.com', $net, 90, $now)['code'], $now)['user'];
$bruno = $db->checkCode('bruno@example.com', $db->newCode('bruno@example.com', $net, 90, $now)['code'], $now)['user'];
[$a, $b] = [(int) $anna['id'], (int) $bruno['id']];
$bought = $rome('2026-12-29 21:10');
$event = ['type' => 'payment.succeeded', 'data' => ['id' => 'pay_9', 'variant_id' => 'plan_lancio', 'currency' => 'eur', 'total' => ['amount' => '9.99', 'currency' => 'eur', 'decimals' => 2], 'paid_at' => gmdate('Y-m-d\TH:i:s.000\Z', $bought), 'metadata' => ['cites_user' => (string) $a, 'cites_lang' => 'en']]];
WhopNotice::apply($db, $event, $variants, $bought + 4000);
$purchase = $db->purchaseToWithdraw($a, $bought + 4000);
$check('dell’acquisto restano numero, prezzo, lingua e ora del pagamento', $purchase !== null && [$purchase['payment'], (float) $purchase['price'], $purchase['lang'], (int) $purchase['bought_at']] === ['pay_9', 9.99, 'en', $bought]);
$end = ProOffer::lastDay($bought);
$check('si può recedere fino all’ultimo giorno, e il sito ne lascia tre in più', $db->purchaseToWithdraw($a, $end) !== null && $db->purchaseToWithdraw($a, $end + 3 * 86400) !== null && $db->purchaseToWithdraw($a, $end + 3 * 86400 + 1) === null);
$check('solo dal proprio acquisto', $db->purchaseToWithdraw($b, $bought) === null && !$db->withdraw($b, 'pay_9', 'Bruno', $bought) && !$db->withdraw($a, 'pay_altro', 'Anna', $bought) && $db->toRefund() === []);
$letter = $db->nextLetter($bought);
$check('dopo l’acquisto parte la conferma', $letter !== null && $letter['kind'] === 'bought' && $letter['email'] === 'anna@example.com' && $letter['payment'] === 'pay_9');
$check('mentre qualcuno la manda gli altri non la vedono', $db->nextLetter($bought + 60) === null);
$again = $db->nextLetter($bought + 300);
$check('se non è partita si riprova, sempre meno spesso', $again !== null && $again['id'] === $letter['id'] && $db->nextLetter($bought + 300 + 1199) === null && $db->nextLetter($bought + 300 + 1200) !== null);
$before = $db->sentToday($bought + 1600);
$db->letterSent((int) $again['id'], $bought + 1600);
$check('partita una volta non riparte, e conta tra le email di oggi', $db->nextLetter($bought + 5 * 86400) === null && $db->sentToday($bought + 1600) === $before + 1);
$at = $rome('2027-01-05 18:42');
$check('il recesso spegne subito il Pro', $db->withdraw($a, 'pay_9', 'Anna <b>Rossi</b>', $at) && (int) $db->userById($a)['pro'] === 0 && $db->purchaseToWithdraw($a, $at) === null);
$check('ripeterlo non cambia niente', !$db->withdraw($a, 'pay_9', 'Anna Rossi', $at + 5) && count($db->toRefund()) === 1 && (int) $db->toRefund()[0]['withdrawn_at'] === $at);
$letters = [$db->nextLetter($at), $db->nextLetter($at), $db->nextLetter($at)];
$check('partono la ricevuta e l’avviso di rimborso', array_column(array_filter($letters), 'kind') === ['withdrawn', 'refund']);
$check('una contestazione vinta non ridà il Pro a chi ha già receduto', WhopNotice::apply($db, ['type' => 'dispute.updated', 'data' => ['status' => 'won', 'payment' => ['id' => 'pay_9']]], $variants, $at + 10) === 'ignored' && (int) $db->userById($a)['pro'] === 0);
$tried = [];
for ($time = $at + 60; $time < $at + 4 * 86400; $time += 60) {
    while (($next = $db->nextLetter($time)) !== null) {
        $tried[$next['kind']][] = $time - $at;
    }
}
$check('sei tentativi a testa, l’ultimo il giorno dopo', array_map(count(...), $tried) === ['withdrawn' => 5, 'refund' => 5] && $tried['refund'][4] > 86400 && $tried['refund'][4] < 2 * 86400);
$db->deleteUser($a);
$left = $db->toRefund();
$check('cancellandosi resta solo il rimborso da fare, senza email', count($left) === 1 && $left[0]['payment'] === 'pay_9' && $left[0]['email'] === null && $left[0]['user_id'] === null);
$back = ['type' => 'refund.updated', 'data' => ['status' => 'succeeded', 'payment_id' => 'pay_9', 'amount' => ['amount' => '9.99', 'currency' => 'eur', 'decimals' => 2]]];
$check('arrivato il rimborso non resta niente', WhopNotice::apply($db, $back, $variants, $at + 86400) === 'taken' && $db->toRefund() === [] && $db->pricePaid('pay_9') === null);
WhopNotice::apply($db, ['data' => ['id' => 'pay_10', 'metadata' => ['cites_user' => (string) $b]] + $event['data']] + $event, $variants, $bought);
$db->deleteUser($b);
$check('chi si cancella senza recedere non lascia né acquisto né email', $db->pricePaid('pay_10') === null && $db->nextLetter($bought + 9999) === null);

echo 'Email sugli acquisti' . PHP_EOL;
foreach (['it' => ['9,99', '29 dicembre 2026', 'martedì 12 gennaio 2027', '5 gennaio 2027 alle 18:42, ora italiana', 'martedì 19 gennaio 2027', 'Conferma recesso'], 'en' => ['€9.99', '29 December 2026', 'Tuesday 12 January 2027', '5 January 2027 at 18:42, Italian time', 'Tuesday 19 January 2027', 'Confirm withdrawal']] as $lang => [$price, $day, $until, $received, $refundBy, $button]) {
    $row = ['kind' => 'bought', 'lang' => $lang, 'name' => 'Anna <b>Rossi</b>', 'withdrawn_at' => $at] + (array) $letter;
    $mail = PurchaseMail::compose($row, $full->seller());
    $parts = [$price, $day, $until, 'pay_9', 'anna@example.com', 'Via Prova 1', CITES_EMAIL, $button];
    foreach (ProOffer::TERMS as $section) {
        array_push($parts, translate($lang, "terms.$section.title"), ...explode("\n", translate($lang, "terms.$section.text", ['seller' => $full->seller()])));
    }
    $html = html_entity_decode((string) preg_replace('/<[^>]+>/', '', $mail['html']), ENT_QUOTES | ENT_HTML5);
    $absent = array_filter($parts, static fn (string $part): bool => mb_stripos($mail['text'], $part) === false || !str_contains($html, $part));
    $check("la conferma ($lang) dice cosa, quanto, chi vende, fino a quando ripensarci e tutte le condizioni" . ($absent === [] ? '' : ': manca ' . implode(' | ', $absent)), $absent === []);
    $receipt = PurchaseMail::compose(['kind' => 'withdrawn'] + $row, $full->seller());
    $absent = array_filter(['Anna <b>Rossi</b>', 'pay_9', $day, 'anna@example.com', $received, $refundBy, $price], static fn (string $part): bool => !str_contains($receipt['text'], $part));
    $check("la ricevuta ($lang) dice chi, da cosa, giorno e ora, ed entro quando torna il denaro" . ($absent === [] ? '' : ': manca ' . implode(' | ', $absent)), $absent === []);
    $check("il nome ($lang) resta testo e nessuna email ha link", str_contains($receipt['html'], 'Anna &lt;b&gt;Rossi&lt;/b&gt;') && !str_contains($mail['html'] . $receipt['html'], 'href') && !str_contains($mail['text'] . $receipt['text'], '://') && preg_match('/\{\w+\}|\b(?:mail|terms)\.[a-z]/', $mail['text'] . $receipt['text']) === 0);
}
$notice = PurchaseMail::compose(['kind' => 'refund', 'email' => null, 'price' => null, 'withdrawn_at' => $at] + $row, '');
$check('l’avviso di rimborso funziona anche se l’account o il prezzo non ci sono più', str_contains($notice['text'], 'pay_9') && str_contains($notice['text'], 'Entro: martedì 19 gennaio 2027') && str_contains($notice['text'], 'Account: eliminato') && !str_contains($notice['text'], 'Da rimborsare:'));

echo 'Posta' . PHP_EOL;
$message = LoginMail::compose('042917', 'it', 10);
$check('il codice è già nell’oggetto', $message['subject'] === '042917 è il tuo codice per Cites' && str_contains($message['text'], "\n042917\n") && str_contains($message['html'], '>042917<'));
$check('in inglese', LoginMail::compose('042917', 'en', 10)['subject'] === '042917 is your Cites code');
$check('dice perché arriva e non ha link', str_contains($message['text'], 'Ti scriviamo perché') && !str_contains($message['html'], 'href') && !str_contains($message['text'], '://'));
$box = ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'secure' => 'none', 'user' => 'info@example.com', 'password' => 'segreta', 'from' => 'info@example.com', 'name' => 'Cites'];
$raw = (new Mailer($box, ''))->build('anna@example.com', $message);
[$head, $rest] = explode("\r\n\r\n", $raw, 2);
$check('intestazioni complete e in ASCII', preg_match('/^[\x20-\x7e\r\n]+$/D', $head) === 1 && str_contains($head, "\r\nTo: <anna@example.com>\r\n") && str_contains($head, 'Subject: =?UTF-8?B?' . base64_encode($message['subject']) . '?='));
$check('solo CRLF e righe corte', preg_match('/(?<!\r)\n|\r(?!\n)/', $raw) === 0 && max(array_map(strlen(...), explode("\r\n", $raw))) <= 998);
$check('testo e HTML', preg_match_all('/^Content-Type: text\/(plain|html); charset=utf-8\r$/m', $rest) === 2);
try {
    (new Mailer($box, ''))->build("anna@example.com\r\nBcc: tutti@example.com", $message);
    $check('un indirizzo con un a capo viene respinto', false);
} catch (MailException) {
    $check('un indirizzo con un a capo viene respinto', true);
}
try {
    (new Mailer($box, ''))->send('anna@example.com', $message);
    $check('casella irraggiungibile: errore senza password', false);
} catch (MailException $error) {
    $check('casella irraggiungibile: errore senza password', !str_contains($error->getMessage(), 'segreta'));
}
$check('senza password non prova nemmeno', !(new Mailer(['password' => ''] + $box, ''))->isReady());

echo 'Indirizzi' . PHP_EOL;
$rules = (string) file_get_contents(CITES_PUBLIC . '/.htaccess');
$router = (string) file_get_contents(dirname(CITES_PUBLIC) . '/dev/router.php');
foreach (['gestione' => 'gestione.php', 'api/account' => 'api/account.php', 'api/checkout' => 'api/checkout.php', 'api/whop' => 'api/whop.php'] as $path => $target) {
    $check("/$path funziona online e in locale", str_contains($rules, "RewriteRule ^$path/?$ $target [L,QSA]") && str_contains($router, "'/$path' => ['$target', []]") && is_file(CITES_PUBLIC . '/' . $target));
    $check("/$path non resta in nessuna cache", preg_match('/<FilesMatch "\^\(([a-z|]+)\)\\\\\.php\$">\s+Header set Cache-Control "private, no-store"/', $rules, $match) === 1 && in_array(basename($target, '.php'), explode('|', $match[1]), true));
}
foreach (['it', 'en'] as $lang) {
    foreach (['create', 'privacy', 'terms'] as $page) {
        $path = ltrim(page_path($page, $lang), '/');
        $check("/$path funziona online e in locale", preg_match('#RewriteRule \^' . $path . '/\?\$ (\w+\.php)#', $rules, $match) === 1 && is_file(CITES_PUBLIC . '/' . $match[1]) && preg_match("#'/$path' => \['" . preg_quote($match[1], '#') . "'#", $router) === 1);
    }
}
$check('gli account stanno fuori dal sito', !str_starts_with((new ReflectionMethod(Settings::class, 'defaultDir'))->invoke(null), CITES_PUBLIC));
$check('e fuori da git', str_contains((string) file_get_contents(dirname(CITES_PUBLIC) . '/.gitignore'), "\ndata/\n"));
$example = Settings::from((array) parse_ini_file(dirname(CITES_PUBLIC) . '/dev/config.example.ini', true, INI_SCANNER_RAW), '/');
$check('il modello delle impostazioni è valido e senza segreti', $example->owners === [] && $example->mail['transport'] === 'smtp' && $example->mail['password'] === '' && $example->whop['api_key'] === '' && $example->whop['webhook_secret'] === '' && $example->whop['seller'] === '' && !$example->canSell());
