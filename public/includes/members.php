<?php

declare(strict_types=1);

/*
 * Riquadri dell'editor che riguardano l'account: accesso con il codice, menu dell'account, Pro, recesso e immagine pronta.
 * Li accende e li spegne assets/js/editor/account.js.
 */

/** Accesso: prima l'email, poi il codice di sei cifre. */
function render_login(bool $hidden): void
{
    $knob = '<span class="knob">' . icon('arrow-right', 18, 2) . '</span>';
    ?>
  <aside class="panel scrollbar-thin relative" aria-label="<?= te('in.label') ?>" data-panel-login data-when="out"<?= $hidden ? ' hidden' : '' ?>>
    <div class="mx-auto flex w-full max-w-[27rem] flex-col gap-5 px-5 pb-6 pt-6 sm:px-6 lg:my-auto lg:gap-7 lg:py-12">
      <p class="rounded-2xl border border-line-2 px-4 py-3 text-[0.8125rem] leading-[1.45] text-soft" data-inapp hidden><?= te('in.inapp') ?></p>

      <form class="flex flex-col gap-4 lg:gap-6" novalidate data-login-email>
        <div class="flex flex-col gap-2.5 lg:gap-4">
          <h2 class="display text-[clamp(1.875rem,7.5vw,2.5rem)] lg:text-[3.25rem]"><?= te('in.title.a') ?> <span class="accent"><?= te('in.title.b') ?></span><span class="text-blue-2">.</span></h2>
          <p class="text-[0.9375rem] leading-[1.5] text-soft lg:text-base"><?= te('in.text') ?></p>
        </div>
        <div class="flex flex-col gap-2">
          <label for="login-email" class="label"><?= te('in.email') ?></label>
          <input id="login-email" type="email" class="field" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="254" required placeholder="<?= te('in.email.placeholder') ?>" aria-describedby="login-email-error">
          <p id="login-email-error" class="text-[0.8125rem] font-medium leading-[1.4] text-[#ff9d8a]" role="alert" data-login-error hidden></p>
        </div>
        <button type="submit" class="btn btn-solid btn-knob min-h-14 w-full"><?= te('in.send') ?><?= $knob ?></button>
        <p class="text-xs leading-[1.5] text-muted" data-login-note><?= te('in.note') ?> <button type="button" class="font-semibold text-paper underline decoration-line-3 underline-offset-4 hover:decoration-paper" data-action="pro"><?= te('in.note.pro') ?></button></p>
        <p class="text-xs leading-[1.5] text-muted" data-login-note><?= te('in.privacy') ?> <a class="font-semibold text-paper underline decoration-line-3 underline-offset-4 hover:decoration-paper" href="<?= e(page_path('privacy')) ?>"><?= te('footer.privacy') ?></a>.</p>
      </form>

      <form class="flex flex-col gap-4 lg:gap-6" novalidate data-login-code hidden>
        <div class="flex flex-col gap-2.5 lg:gap-4">
          <h2 class="display text-[clamp(1.875rem,7.5vw,2.5rem)] lg:text-[3.25rem]"><?= te('in.code.title.a') ?> <span class="accent"><?= te('in.code.title.b') ?></span><span class="text-blue-2">.</span></h2>
          <p class="text-[0.9375rem] leading-[1.5] text-soft lg:text-base"><?= te('in.code.text') ?> <strong class="font-semibold text-paper wrap-anywhere" data-login-address></strong>.</p>
          <?php // Sopra il campo: sotto, la tastiera del telefono lo coprirebbe. ?>
          <p class="rounded-2xl border border-line-2 px-4 py-3 text-[0.8125rem] leading-[1.45] text-soft"><strong class="font-semibold text-paper"><?= te('in.code.spam.a') ?></strong> <?= te('in.code.spam.b') ?></p>
        </div>
        <div class="flex flex-col gap-2">
          <label for="login-code" class="label"><?= te('in.code') ?></label>
          <input id="login-code" type="text" class="field py-3 text-center font-mono text-[1.625rem] tracking-[0.42em] indent-[0.42em]" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required aria-describedby="login-code-error login-code-hint">
          <p id="login-code-error" class="text-[0.8125rem] font-medium leading-[1.4] text-[#ff9d8a]" role="alert" data-login-error hidden></p>
          <p id="login-code-hint" class="text-xs leading-[1.45] text-muted"><?= te('in.code.hint') ?></p>
        </div>
        <button type="submit" class="btn btn-solid btn-knob min-h-14 w-full"><?= te('in.enter') ?><?= $knob ?></button>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-[0.8125rem] font-semibold">
          <button type="button" class="min-h-11 text-paper disabled:text-faint" data-login-again><?= te('in.again') ?></button>
          <button type="button" class="min-h-11 text-muted hover:text-paper" data-login-back><?= te('in.back') ?></button>
        </div>
      </form>
    </div>
  </aside>
<?php
}

/** Finestra che sale dal basso sul telefono e sta al centro sul computer. */
function open_dialog(string $name, string $label): void
{
    ?>
<dialog class="dialog" aria-label="<?= e($label) ?>" data-dialog="<?= e($name) ?>">
  <div class="relative flex flex-col gap-5 px-6 pb-7 pt-6 sm:px-8 sm:pb-8 sm:pt-7">
    <div class="flex items-center justify-between gap-4">
      <p class="label flex items-center gap-2.5"><span class="dot" aria-hidden="true"></span><?= e($label) ?></p>
      <button type="button" class="icon-btn -mr-2 size-11 icon-btn-bare" aria-label="<?= te('nav.close.short') ?>" data-dialog-close><?= icon('close', 18, 1.8) ?></button>
    </div>
<?php
}

function close_dialog(): void
{
    echo "  </div>\n</dialog>\n";
}

/** Email, tipo di account, recesso, uscita e cancellazione. */
function render_account_dialog(): void
{
    open_dialog('account', t('me.label'));
    ?>
    <div class="flex flex-col gap-1">
      <p class="break-all text-lg font-bold leading-snug" data-me-email></p>
      <p class="text-[0.9375rem] leading-[1.5] text-soft" data-me-plan data-free="<?= te('me.free') ?>" data-pro="<?= te('me.pro') ?>"></p>
    </div>
    <div class="flex flex-col gap-2.5">
      <button type="button" class="btn btn-solid min-h-14" data-me-upgrade data-action="pro"><?= te('pro.discover') ?></button>
      <a class="btn btn-ghost" data-me-manage hidden><?= te('me.manage') ?></a>
      <button type="button" class="btn btn-ghost" data-me-leave><?= te('me.leave') ?></button>
    </div>
    <div class="flex flex-col gap-2.5 rounded-2xl border border-line-2 px-4 py-3.5" data-me-purchase hidden>
      <p class="text-[0.8125rem] leading-[1.5] text-soft" data-me-until></p>
      <button type="button" class="chip min-h-11 self-start" data-me-withdraw><?= te('withdraw.open') ?></button>
    </div>
    <div class="border-t border-line pt-4 text-[0.8125rem] leading-[1.5] text-muted">
      <button type="button" class="min-h-11 font-semibold text-muted underline decoration-line-3 underline-offset-4 hover:text-paper" aria-expanded="false" aria-controls="me-delete" data-me-delete><?= te('me.delete') ?></button>
      <div id="me-delete" class="flex flex-col gap-3 pt-1" data-me-confirm hidden>
        <p><?= te('me.delete.text') ?> <strong class="font-semibold text-paper" data-me-refund hidden><?= te('me.delete.refund') ?></strong></p>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="chip min-h-11 border-[#ff9d8a] text-[#ff9d8a]" data-me-delete-yes><?= te('me.delete.yes') ?></button>
          <button type="button" class="chip min-h-11" data-me-delete-no><?= te('me.delete.no') ?></button>
        </div>
      </div>
    </div>
<?php
    close_dialog();
}

/** @param array{open:bool,launch:bool,price:string,full:string} $offer */
function render_pro_dialog(array $offer): void
{
    $points = [t('pro.point.templates'), t('pro.point.clean'), t('pro.point.once')];
    open_dialog('pro', 'Cites Pro');
    ?>
    <div class="flex flex-col gap-3">
      <h2 class="display text-[2.125rem] sm:text-[2.5rem]"><?= te('pro.title.a') ?> <span class="accent"><?= te('pro.title.b') ?></span><span class="text-blue-2">.</span></h2>
      <p class="text-[0.9375rem] leading-[1.5] text-soft" data-pro-reason data-text="<?= te('pro.text') ?>"><?= te('pro.text') ?></p>
    </div>
    <ul class="flex flex-col gap-2.5">
      <?php foreach ($points as $point) : ?>
      <li class="flex items-start gap-3 text-[0.9375rem] leading-[1.45]"><span class="mt-0.5 text-blue-3"><?= icon('check', 18, 2.2) ?></span><?= e($point) ?></li>
      <?php endforeach; ?>
    </ul>
    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-t border-line pt-5">
      <p class="text-[2.5rem] font-extrabold leading-none tracking-[-0.04em]"><?= e($offer['price']) ?></p>
      <p class="text-[0.8125rem] leading-[1.45] text-muted"><?= $offer['launch'] ? te('pro.launch', ['full' => $offer['full'], 'seats' => (string) ProOffer::LAUNCH_SEATS]) : te('pro.once') ?></p>
    </div>
    <div class="flex flex-col gap-2.5">
      <?php if ($offer['open']) : ?>
      <?php // Chi vende e come ripensarci stanno sopra il pulsante: la legge li vuole prima dell'ordine. ?>
      <p class="text-[0.8125rem] leading-[1.5] text-soft"><?= te('pro.pay.note') ?> <a class="font-semibold text-paper underline decoration-line-3 underline-offset-4 hover:decoration-paper" href="<?= e(page_path('terms')) ?>" target="_blank"><?= te('terms.title') ?></a>.</p>
      <button type="button" class="btn btn-solid btn-knob min-h-14" data-pro-buy><?= te('pro.pay') ?><span class="knob"><?= icon('arrow-up-right', 18, 2) ?></span></button>
      <p class="text-balance text-center text-[0.8125rem] font-medium leading-[1.45] text-[#ff9d8a]" role="alert" data-pro-error hidden></p>
      <?php else : ?>
      <button type="button" class="btn btn-solid min-h-14" disabled><?= te('pro.soon') ?></button>
      <p class="text-balance text-center text-xs leading-[1.45] text-muted"><?= te('pro.soon.note') ?></p>
      <?php endif; ?>
      <button type="button" class="btn btn-ghost" data-pro-free data-dialog-close><?= te('pro.free') ?></button>
    </div>
<?php
    close_dialog();
}

/** Recesso: chi recede, da quale contratto e dove arriva la ricevuta, poi una sola conferma. */
function render_withdraw_dialog(): void
{
    open_dialog('withdraw', t('withdraw.label'));
    ?>
    <form class="flex flex-col gap-5" novalidate data-withdraw-form>
      <div class="flex flex-col gap-3">
        <h2 class="display text-[2.125rem] sm:text-[2.5rem]"><?= te('withdraw.title.a') ?> <span class="accent"><?= te('withdraw.title.b') ?></span><span class="text-blue-2">.</span></h2>
        <p class="text-[0.9375rem] leading-[1.5] text-soft"><?= te('withdraw.text') ?></p>
      </div>
      <dl class="flex flex-col gap-3 border-y border-line py-4 text-[0.9375rem] leading-[1.45]">
        <?php foreach (['contract', 'receipt'] as $row) : ?>
        <div>
          <dt class="text-xs text-muted"><?= te("withdraw.$row") ?></dt>
          <dd class="font-semibold wrap-anywhere" data-withdraw-<?= $row ?>></dd>
        </div>
        <?php endforeach; ?>
      </dl>
      <div class="flex flex-col gap-2">
        <label for="withdraw-name" class="label"><?= te('withdraw.name') ?></label>
        <input id="withdraw-name" type="text" class="field" autocomplete="name" maxlength="80" required aria-describedby="withdraw-error">
        <p id="withdraw-error" class="text-[0.8125rem] font-medium leading-[1.4] text-[#ff9d8a]" role="alert" data-withdraw-error hidden></p>
      </div>
      <div class="flex flex-col gap-2.5">
        <button type="submit" class="btn btn-solid min-h-14"><?= te('withdraw.confirm') ?></button>
        <button type="button" class="btn btn-ghost" data-dialog-close><?= te('withdraw.keep') ?></button>
      </div>
    </form>
    <div class="flex flex-col gap-5" data-withdraw-done hidden>
      <h2 class="display text-[2.125rem] sm:text-[2.5rem]"><?= te('withdraw.done.a') ?> <span class="accent"><?= te('withdraw.done.b') ?></span><span class="text-blue-2">.</span></h2>
      <p class="text-[0.9375rem] leading-[1.5] text-soft wrap-anywhere" role="status" data-withdraw-result></p>
      <button type="button" class="btn btn-solid min-h-14" data-dialog-close><?= te('withdraw.close') ?></button>
    </div>
<?php
    close_dialog();
}

/** Dentro Instagram, TikTok e simili il download non parte: l'immagine si salva da qui. */
function render_saved_dialog(): void
{
    open_dialog('saved', t('save.label'));
    ?>
    <div class="flex flex-col gap-2">
      <h2 class="display text-[1.75rem]"><?= te('save.title.a') ?> <span class="accent"><?= te('save.title.b') ?></span><span class="text-blue-2">.</span></h2>
      <p class="text-[0.9375rem] leading-[1.5] text-soft"><?= te('save.text') ?></p>
    </div>
    <div class="scrollbar-none -mx-6 flex snap-x gap-3 overflow-x-auto px-6 sm:-mx-8 sm:px-8" data-saved-images></div>
    <button type="button" class="btn btn-solid min-h-14" data-saved-share hidden><?= icon('share', 18, 1.8) ?><?= te('save.share') ?></button>
    <div class="rounded-2xl border border-line-2 px-4 py-3.5 text-[0.8125rem] leading-[1.5] text-soft">
      <p class="font-semibold text-paper"><?= te('save.browser.title') ?></p>
      <p class="mt-1"><?= te('save.browser.text') ?></p>
    </div>
<?php
    close_dialog();
}
