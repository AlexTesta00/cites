<?php

declare(strict_types=1);

/*
 * Pagina privata di chi gestisce Cites: chi ha il Pro, come darlo e toglierlo, stato di posta e acquisto.
 * Per tutti gli altri risponde come una pagina che non esiste. È solo in italiano e funziona senza script.
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/PurchaseMail.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');

$account = current_account();
if ($account === null || !$account['owner']) {
    require __DIR__ . '/404.php';
    exit;
}

$settings = Settings::current();
$accounts = accounts();
$now = time();
send_letters($now); // se un'email su un acquisto è rimasta indietro, questa è una buona occasione

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['azione'] ?? '';
    $email = is_string($_POST['email'] ?? null) ? Accounts::normalizeEmail($_POST['email']) : null;
    $result = 'errore';
    if (is_same_origin() && $email !== null) {
        $hasPro = (int) ($accounts->userByEmail($email)['pro'] ?? 0) === 1;
        if ($action === 'dai') {
            // Chi l'ha comprato resta "comprato": serve a ritrovarlo in caso di rimborso.
            if (!$hasPro) {
                $accounts->givePro($email, 'gift', null, $now);
            }
            $result = $hasPro ? 'gia' : 'dato';
        } elseif ($action === 'togli') {
            $accounts->takePro($email);
            $result = 'tolto';
        }
    }
    header('Location: /gestione?esito=' . $result, true, 303);
    exit;
}

$messages = [
    'dato' => 'Fatto: ha il Pro. Se non è ancora entrata, quella persona lo trova al primo accesso.',
    'gia' => 'Quell’email ha già il Pro.',
    'tolto' => 'Fatto: il Pro non c’è più.',
    'errore' => 'Non ha funzionato: controlla l’email e riprova.',
];
$message = $messages[is_string($_GET['esito'] ?? null) ? $_GET['esito'] : ''] ?? null;

$totals = $accounts->totals();
$proUsers = $accounts->proUsers();
$latest = $accounts->latestFree(30);
$toRefund = $accounts->toRefund();
$problems = $settings->problems(8);
$missing = $settings->missingToSell();
$mailReady = (new Mailer($settings->mail, $settings->dir))->isReady();

$day = static fn (mixed $time): string => $time === null ? '—' : (new DateTimeImmutable('@' . (int) $time))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y, H:i');
$state = static fn (bool $ok): string => '<span class="dot ' . ($ok ? 'dot-halo' : 'bg-[#ff9d8a]') . '" aria-hidden="true"></span>';
$post = static function (string $action, string $email, string $label, string $class): void {
    ?>
    <form method="post" action="/gestione">
      <input type="hidden" name="azione" value="<?= e($action) ?>"><input type="hidden" name="email" value="<?= e($email) ?>">
      <button type="submit" class="chip chip-sm <?= $class ?>"><?= e($label) ?></button>
    </form>
<?php
};

render_head([
    'page' => 'gestione',
    'title' => 'Gestione · Cites',
    'description' => 'Pagina privata.',
    'canonical' => CITES_SITE_URL . '/gestione',
    'robots' => 'noindex,nofollow',
]);
?>
<header class="flex items-center justify-between gap-4 border-b border-line px-[6%] py-2.5">
  <a href="/" class="flex min-h-11 items-center" aria-label="<?= te('nav.home.back') ?>"><?= wordmark('text-[1.3125rem]') ?></a>
  <a href="/crea" class="btn btn-ghost min-h-11 px-4 text-[0.8125rem]">Vai all’editor</a>
</header>

<main id="main" class="mx-auto flex max-w-[62rem] flex-col gap-12 px-[6%] pb-20 pt-10 lg:pt-14">
  <div class="flex flex-col gap-3">
    <h1 class="display text-[clamp(2.5rem,7vw,4.25rem)]">Chi ha il <span class="accent">Pro</span><span class="text-blue-2">.</span></h1>
    <p class="max-w-[36em] text-[0.9375rem] leading-[1.55] text-soft">Questa pagina la vedi solo tu, che il Pro ce l’hai sempre. Per gli altri è una pagina che non esiste.</p>
    <?php if ($message !== null) : ?>
    <p class="rounded-2xl border border-line-3 px-4 py-3 text-[0.9375rem] font-semibold" role="status"><?= e($message) ?></p>
    <?php endif; ?>
  </div>

  <?php if ($toRefund !== []) : ?>
  <section class="flex flex-col gap-4" aria-labelledby="rimborsi">
    <h2 id="rimborsi" class="label">Da rimborsare</h2>
    <p class="max-w-[36em] text-[0.9375rem] leading-[1.55] text-soft">Ci hanno ripensato e il loro Pro è già spento. Su Whop apri il pagamento e rimborsa tutto: quando Whop lo conferma spariscono da qui.</p>
    <ul class="flex flex-col">
      <?php foreach ($toRefund as $purchase) : ?>
      <li class="border-t border-line py-3.5">
        <p class="font-semibold wrap-anywhere"><?= $purchase['price'] === null ? '' : e(ProOffer::price((float) $purchase['price'], 'it')) . ' · ' ?><?= e((string) $purchase['payment']) ?></p>
        <p class="text-xs leading-[1.6] text-muted wrap-anywhere">Entro <?= e(PurchaseMail::deadline((int) $purchase['withdrawn_at'], 'it')) ?> · recesso del <?= e($day($purchase['withdrawn_at'])) ?> · <?= e((string) ($purchase['email'] ?? 'account eliminato')) ?></p>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <form method="post" action="/gestione" class="flex flex-col gap-3">
    <label for="email" class="label">Dai il Pro a</label>
    <div class="flex flex-wrap gap-3">
      <input id="email" name="email" type="email" class="field min-h-14 flex-[1_1_16rem]" inputmode="email" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="254" required placeholder="nome@esempio.it">
      <input type="hidden" name="azione" value="dai">
      <button type="submit" class="btn btn-solid min-h-14 flex-[0_1_auto] px-7">Dai il Pro</button>
    </div>
    <p class="text-xs leading-[1.5] text-muted">Vale anche per chi non è ancora entrato: basta che poi usi questa email.</p>
  </form>

  <dl class="grid grid-cols-2 gap-x-6 gap-y-8 border-y border-line py-7 sm:grid-cols-4">
    <?php foreach ([[$totals['joined'], 'Iscritti'], [$totals['pro'], 'Con il Pro'], [$totals['bought'], 'Comprati'], [$accounts->sentToday($now) . ' / ' . $settings->mail['daily_max'], 'Email mandate oggi']] as [$value, $label]) : ?>
    <div class="flex flex-col-reverse justify-end gap-2">
      <dt class="label"><?= e($label) ?></dt>
      <dd class="text-[2rem] font-extrabold leading-none tracking-[-0.03em]"><?= e((string) $value) ?></dd>
    </div>
    <?php endforeach; ?>
  </dl>

  <section class="flex flex-col gap-3 text-[0.9375rem] leading-[1.5]" aria-labelledby="servizi">
    <h2 id="servizi" class="label">Servizi</h2>
    <p class="flex items-baseline gap-3"><?= $state($mailReady) ?><span><strong>Posta:</strong> <?= $mailReady ? 'pronta a mandare i codici.' : 'da configurare, per ora nessuno può entrare.' ?></span></p>
    <p class="flex items-baseline gap-3"><?= $state($missing === []) ?><span><strong>Acquisto:</strong> <?= $missing === [] ? ($settings->whop['sandbox'] ? 'aperto, ma nell’ambiente di prova di Whop.' : 'aperto.') : 'in arrivo. In config.ini manca: ' . e(implode(', ', $missing)) . '.' ?></span></p>
  </section>

  <section class="flex flex-col gap-4" aria-labelledby="con-pro">
    <h2 id="con-pro" class="label">Con il Pro</h2>
    <?php if ($proUsers === []) : ?>
    <p class="text-[0.9375rem] text-muted">Ancora nessuno, a parte te.</p>
    <?php endif; ?>
    <ul class="flex flex-col">
      <?php foreach ($proUsers as $user) : ?>
      <li class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-line py-3.5">
        <div class="min-w-0">
          <p class="break-all font-semibold"><?= e((string) $user['email']) ?></p>
          <p class="text-xs leading-[1.6] text-muted"><?= $user['pro_source'] === 'whop' ? 'Comprato' : 'Regalato' ?> il <?= e($day($user['pro_at'])) ?><?= $user['joined_at'] === null ? ' · non è ancora entrata' : '' ?><?= $user['pro_source'] === 'whop' ? ' · ' . e((string) $user['payment']) : '' ?></p>
        </div>
        <details class="group flex items-center">
          <summary class="chip chip-sm cursor-pointer list-none group-open:hidden">Togli</summary>
          <?php $post('togli', (string) $user['email'], 'Sì, togli il Pro', 'border-[#ff9d8a] text-[#ff9d8a]'); ?>
        </details>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="flex flex-col gap-4" aria-labelledby="ultimi">
    <h2 id="ultimi" class="label">Ultimi iscritti gratuiti</h2>
    <?php if ($latest === []) : ?>
    <p class="text-[0.9375rem] text-muted">Ancora nessuno.</p>
    <?php endif; ?>
    <ul class="flex flex-col">
      <?php foreach ($latest as $user) : ?>
      <li class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-line py-3.5">
        <div class="min-w-0">
          <p class="break-all font-semibold"><?= e((string) $user['email']) ?></p>
          <p class="text-xs leading-[1.6] text-muted">Dal <?= e($day($user['joined_at'])) ?></p>
        </div>
        <?php $settings->isOwner((string) $user['email']) ? print('<span class="text-xs text-muted">Sei tu</span>') : $post('dai', (string) $user['email'], 'Dai il Pro', ''); ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <?php if ($problems !== []) : ?>
  <section class="flex flex-col gap-3" aria-labelledby="problemi">
    <h2 id="problemi" class="label">Ultimi problemi (ora UTC)</h2>
    <ul class="flex flex-col gap-2 font-mono text-xs leading-[1.6] text-soft">
      <?php foreach ($problems as $problem) : ?>
      <li class="break-words"><?= e($problem) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</main>
</body>
</html>
