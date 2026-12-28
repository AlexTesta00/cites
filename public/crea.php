<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/session.php';
require __DIR__ . '/includes/members.php';

// La pagina cambia da persona a persona: nessuna copia nel browser o nella CDN (vedi anche .htaccess).
header('Cache-Control: private, no-store');
$account = current_account();
$offer = pro_offer(cites_lang());
$whenIn = 'data-when="in"' . ($account === null ? ' hidden' : '');
$whenOut = 'data-when="out"' . ($account !== null ? ' hidden' : '');
$whenFree = 'data-when="free"' . ($account === null || $account['pro'] ? ' hidden' : '');

$shared = shared_quote();
$title = t('meta.create.title');
$description = t('meta.create.description');
$ogTitle = $title;
$ogDescription = $description;
if ($shared !== null && $shared['text'] !== '') {
    $short = mb_strimwidth($shared['text'], 0, 90, '…');
    $ogTitle = t('meta.shared.title', ['text' => $short]);
    $ogDescription = $shared['author'] !== '' ? '— ' . $shared['author'] : $description;
}

render_head([
    'page' => 'create',
    'title' => $title,
    'description' => $description,
    'og_title' => $ogTitle,
    'og_description' => $ogDescription,
    'robots' => $shared !== null ? 'noindex,follow' : 'index,follow',
    // Su Android la tastiera restringe la pagina invece di coprirla (iOS usa visualViewport, vedi main.js).
    'viewport' => 'width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content',
]);

$downloadLabel = '<span data-download-label data-single="' . te('ed.download') . '" data-multi="' . te('ed.download.zip') . '">' . te('ed.download') . '</span>';
$optional = '<span class="font-medium normal-case tracking-normal text-faint">' . te('ed.optional') . '</span>';
?>
<header class="relative z-40 flex flex-none items-center justify-between gap-3 border-b border-line bg-night px-3 py-1.5 sm:px-5 lg:min-h-[4.5rem] lg:px-7 lg:py-2.5" data-editor-bar>
  <div class="flex min-w-0 items-center gap-4">
    <a href="<?= e(page_path('home')) ?>" class="flex min-h-11 items-center pl-1.5 sm:pl-0" aria-label="<?= te('nav.home.back') ?>" data-transition><?= wordmark('text-[1.3125rem]') ?></a>
    <span aria-hidden="true" class="hidden h-[22px] w-px bg-line-2 min-[1100px]:block"></span>
    <h1 class="label sr-only min-[1100px]:not-sr-only min-[1100px]:truncate"><?= te('ed.heading') ?></h1>
  </div>
  <div class="flex items-center gap-0.5 sm:gap-2">
    <span class="mr-2 hidden md:block"><?= lang_switch('create', '', true) ?></span>
    <span class="mr-2 md:hidden" <?= $whenOut ?>><?= lang_switch('create', '', true) ?></span>
    <div class="flex items-center gap-0.5 sm:gap-2" <?= $whenIn ?>>
      <button type="button" class="icon-btn icon-btn-bare" data-action="undo" aria-label="<?= te('ed.undo') ?>" title="<?= te('ed.undo') ?>" disabled><?= icon('undo', 18) ?></button>
      <button type="button" class="icon-btn icon-btn-bare" data-action="redo" aria-label="<?= te('ed.redo') ?>" title="<?= te('ed.redo') ?>" disabled><?= icon('redo', 18) ?></button>
      <button type="button" class="icon-btn icon-btn-bare lg:hidden" data-action="copy-link" aria-label="<?= te('ed.copyLink') ?>" title="<?= te('ed.copyLink') ?>"><?= icon('link', 18) ?></button>
      <button type="button" class="btn btn-ghost hidden px-4 lg:inline-flex" data-action="copy-link"><?= icon('link', 17) ?><?= te('ed.copyLink') ?></button>
      <button type="button" class="icon-btn md:hidden" data-action="share" aria-label="<?= te('ed.share') ?>" hidden><?= icon('share', 18) ?></button>
      <button type="button" class="btn btn-ghost hidden px-4 md:inline-flex" data-action="share" hidden><?= icon('share', 17) ?><?= te('ed.share') ?></button>
      <button type="button" class="btn btn-solid btn-knob hidden sm:inline-flex" data-action="download"><?= $downloadLabel ?><span class="knob knob-down"><?= icon('download', 18, 2) ?></span></button>
      <button type="button" class="icon-btn icon-btn-bare" data-action="account" aria-label="<?= te('ed.account') ?>" title="<?= te('ed.account') ?>" aria-haspopup="dialog"><?= icon('user', 19) ?></button>
    </div>
  </div>
</header>

<main id="main" class="editor lg:grid lg:grid-cols-[18.75rem_minmax(0,1fr)_20rem] xl:grid-cols-[21.25rem_minmax(0,1fr)_22.5rem]" data-editor data-sheet="text" data-sheet-open="true"<?= $account === null ? ' data-locked' : '' ?>>
  <noscript><p class="p-6 text-lg"><?= te('ed.noscript') ?></p></noscript>

  <!-- Anteprima: griglia, impulso, sfera, polvere e il foglio leggermente inclinato -->
  <section class="stage relative flex min-h-0 flex-col overflow-hidden lg:order-2 lg:h-full" aria-label="<?= te('ed.preview') ?>" data-stage>
    <div class="scene" aria-hidden="true">
      <div class="grid-lines stage-grid" data-stage-grid>
        <span class="grid-line left-0" style="--d:100ms"></span>
        <span class="grid-line left-1/4" style="--d:170ms"></span>
        <span class="grid-line left-1/2" style="--d:240ms"></span>
        <span class="grid-line left-3/4" style="--d:310ms"></span>
        <span class="grid-line left-full" style="--d:380ms"></span>
        <span class="pulse left-1/4" style="--rest:520px;--d:1.2s"></span>
      </div>
      <span class="sphere float bottom-[13%] right-[4%] hidden size-28 lg:block"></span>
      <span class="sphere float right-[-22px] top-[18%] size-16 lg:hidden"></span>
      <span class="dot-patch left-[5%] top-[8%] hidden h-24 w-[8.25rem] lg:block"></span>
      <div class="dust" data-dust data-seed="11" data-count="70"></div>
    </div>

    <div class="relative z-[2] flex flex-none items-center justify-between gap-3 px-4 pt-2.5 sm:px-5 lg:order-2 lg:px-7 lg:pb-[22px] lg:pt-1" data-stage-bar>
      <p class="label whitespace-nowrap tracking-[0.16em]" aria-live="polite" data-page-indicator><span class="page-word"><?= te('ed.page') ?> </span><span class="text-paper">01</span> / 01</p>
      <div class="flex items-center gap-2" role="group" aria-label="<?= te('ed.view') ?>">
        <button type="button" class="chip chip-sm hidden bg-[rgb(11_11_12/0.55)] lg:inline-flex" data-action="pro" <?= $whenFree ?>><span class="dot" aria-hidden="true"></span><?= te('pro.remove') ?></button>
        <button type="button" class="chip chip-sm hidden aria-[pressed=false]:bg-[rgb(11_11_12/0.55)] lg:inline-flex" aria-pressed="true" data-view="flat"><?= te('ed.preview') ?></button>
        <button type="button" class="chip chip-sm aria-[pressed=false]:bg-[rgb(11_11_12/0.55)]" aria-pressed="false" data-view="phone"><?= icon('phone', 15) ?><?= te('ed.phone') ?></button>
        <button type="button" class="chip chip-sm aria-[pressed=false]:bg-[rgb(11_11_12/0.55)]" aria-pressed="true" title="<?= te('ed.safe.hint') ?>" data-action="safe" hidden><?= te('ed.safe') ?></button>
      </div>
    </div>

    <div class="relative z-[1] flex min-h-0 flex-1 items-center justify-center p-3 sm:p-4 lg:order-1 lg:px-10 lg:pb-4 lg:pt-10" data-preview-wrap>
      <button type="button" class="compose-inspire btn btn-ghost absolute left-2.5 top-2.5 z-10 min-h-10 gap-2 bg-night/70 px-4 text-sm" data-action="inspire"><span class="text-blue-3"><?= icon('sparkle', 16, 1.8) ?></span><?= te('ed.inspire') ?></button>
      <button type="button" class="compose-done btn btn-solid absolute right-2.5 top-2.5 z-10 min-h-10 px-4 text-sm" data-action="done-typing"><?= te('ed.done') ?></button>
      <div class="tilt-stage">
        <div class="tilt relative" data-tilt>
          <div class="device" data-device>
            <div class="device-screen" data-device-screen>
              <div class="device-chrome device-status" aria-hidden="true">
                <span class="device-clock">9:41</span><span class="device-island"></span>
                <span class="device-icons"><svg width="17" height="11" viewBox="0 0 17 11" fill="currentColor"><rect x="0" y="7" width="3" height="4" rx="1"/><rect x="4.5" y="5" width="3" height="6" rx="1"/><rect x="9" y="2.5" width="3" height="8.5" rx="1"/><rect x="13.5" y="0" width="3" height="11" rx="1"/></svg><svg width="24" height="11" viewBox="0 0 24 11" fill="none"><rect x="0.5" y="0.5" width="20" height="10" rx="3" stroke="currentColor" opacity="0.5"/><rect x="2" y="2" width="15" height="7" rx="1.6" fill="currentColor"/><rect x="21.5" y="3.5" width="1.6" height="4" rx="0.8" fill="currentColor" opacity="0.5"/></svg></span>
              </div>
              <div class="device-chrome feed-only feed-head" aria-hidden="true">
                <span class="device-avatar"></span><span class="font-semibold" data-phone-handle></span>
                <svg class="ml-auto" width="18" height="4" viewBox="0 0 18 4" fill="currentColor"><circle cx="2" cy="2" r="1.8"/><circle cx="9" cy="2" r="1.8"/><circle cx="16" cy="2" r="1.8"/></svg>
              </div>
              <div class="preview-frame relative" data-preview-frame>
                <canvas class="block size-full touch-none" data-preview aria-describedby="marks-hint"></canvas>
                <canvas class="pointer-events-none absolute inset-0 size-full" data-overlay aria-hidden="true"></canvas>
                <div class="device-chrome story-only story-top" aria-hidden="true">
                  <div class="story-bars" data-story-bars></div>
                  <div class="story-head">
                    <span class="device-avatar"></span><span class="font-semibold" data-phone-handle></span><span class="opacity-75" data-phone-now></span>
                    <svg class="ml-auto" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12"/><path d="M18 6 6 18"/></svg>
                  </div>
                </div>
              </div>
              <div class="device-chrome story-only story-reply" aria-hidden="true">
                <span class="story-input" data-phone-reply></span>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M21 3 3 10.5l7 2.5 2.5 7z"/><path d="m10 13 4-4"/></svg>
              </div>
              <div class="device-chrome feed-only feed-actions" aria-hidden="true">
                <div class="flex items-center gap-4">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
                  <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M20 12a8 8 0 0 1-11.6 7.1L4 20l1-4.2A8 8 0 1 1 20 12z"/></svg>
                  <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M21 3 3 10.5l7 2.5 2.5 7z"/><path d="m10 13 4-4"/></svg>
                  <span class="feed-dots" data-feed-dots></span>
                  <svg class="ml-auto" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
                </div>
                <p class="feed-caption"><span class="font-semibold" data-phone-handle></span> <span data-phone-caption></span></p>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="callout hidden" style="--len:150px" aria-hidden="true" data-callout="template">
        <p class="callout-label"><span class="text-muted"><?= te('ed.callout.template') ?></span><span data-callout-text></span></p>
      </div>
      <div class="callout hidden" style="--len:150px" aria-hidden="true" data-callout="format">
        <p class="callout-label"><span class="text-muted"><?= te('ed.callout.format') ?></span><span data-callout-text></span></p>
      </div>
    </div>
  </section>

  <!-- Chi non è entrato vede l'anteprima e l'accesso; il resto dell'editor compare dopo -->
<?php render_login($account !== null); ?>

  <!-- Su telefono e tablet: schede del foglio in basso (toccando quella attiva il foglio si chiude) -->
  <div class="flex justify-between gap-2 border-b border-line px-5 lg:hidden" role="tablist" aria-label="<?= te('ed.sheets') ?>" data-sheet-tabs <?= $whenIn ?>>
    <button type="button" role="tab" id="sheet-tab-text" class="tab min-h-11 text-sm" aria-selected="true" aria-controls="panel-text" data-sheet-tab="text"><?= te('ed.panel.text') ?><span class="dot" aria-hidden="true"></span></button>
    <button type="button" role="tab" id="sheet-tab-templates" class="tab min-h-11 text-sm" aria-selected="false" aria-controls="panel-templates" tabindex="-1" data-sheet-tab="templates"><?= te('ed.panel.templates') ?><span class="dot" aria-hidden="true"></span></button>
    <button type="button" role="tab" id="sheet-tab-custom" class="tab min-h-11 text-sm" aria-selected="false" aria-controls="panel-custom" tabindex="-1" data-sheet-tab="custom"><?= te('ed.panel.custom') ?><span class="dot" aria-hidden="true"></span></button>
    <button type="button" role="tab" id="sheet-tab-marks" class="tab min-h-11 text-sm" aria-selected="false" aria-controls="panel-marks" tabindex="-1" data-sheet-tab="marks"><?= te('ed.panel.marks') ?><span class="dot" aria-hidden="true"></span></button>
  </div>

  <!-- Testo, formato e pagine -->
  <!-- I contenitori che scorrono sono "relative": le caselle sr-only (assolute) restano dentro di loro -->
  <aside id="panel-text" class="panel scrollbar-thin relative lg:order-1 lg:overflow-y-auto lg:border-r lg:border-line" aria-label="<?= te('ed.panel.text') ?>" data-panel-text <?= $whenIn ?>>
    <div class="flex flex-col gap-6 px-5 pb-6 pt-5 sm:px-6 lg:gap-[26px] lg:p-7">
      <div class="flex flex-col gap-2.5">
        <div class="flex items-baseline justify-between gap-3">
          <label for="quote" class="label">(01) <?= te('ed.text') ?></label>
          <span class="font-mono text-[0.6875rem] text-faint" data-char-count>0 / 280</span>
        </div>
        <textarea id="quote" rows="3" class="field min-h-28 resize-y px-4 py-3.5 font-serif text-xl italic leading-[1.35]" maxlength="280" placeholder="<?= te('ed.text.placeholder') ?>" data-input="text" aria-describedby="quote-hint"></textarea>
        <p id="quote-hint" class="text-xs leading-[1.4] text-muted"><?= te('ed.text.hint') ?></p>
      </div>
      <div class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-1" data-meta-fields>
        <div class="flex flex-col gap-2">
          <label for="author" class="label flex items-baseline justify-between gap-3"><?= te('ed.author') ?><?= $optional ?></label>
          <input id="author" type="text" class="field" maxlength="80" autocomplete="off" placeholder="<?= te('ed.author.placeholder') ?>" data-input="author">
        </div>
        <div class="flex flex-col gap-2">
          <label for="work" class="label flex items-baseline justify-between gap-3"><?= te('ed.work') ?><?= $optional ?></label>
          <input id="work" type="text" class="field" maxlength="80" autocomplete="off" placeholder="<?= te('ed.work.placeholder') ?>" data-input="work">
        </div>
      </div>
      <div class="flex flex-col gap-4">
        <label class="flex cursor-pointer items-center justify-between gap-3 text-[0.9375rem] text-soft">
          <?= te('ed.showAuthor') ?>
          <input type="checkbox" class="peer sr-only" data-input="showAuthor" checked><span class="switch"></span>
        </label>
        <fieldset class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
          <legend class="sr-only"><?= te('ed.quotes') ?></legend>
          <span aria-hidden="true" class="whitespace-nowrap text-[0.9375rem] text-soft"><?= te('ed.quotes') ?></span>
          <span class="flex gap-1.5" data-quotes>
            <button type="button" class="chip chip-sm" data-quote-mode="none" aria-pressed="true"><?= te('ed.quotes.none') ?></button>
            <button type="button" class="chip chip-sm font-serif text-base" data-quote-mode="curly" aria-pressed="false" aria-label="“ ”">“ ”</button>
            <button type="button" class="chip chip-sm font-serif text-base" data-quote-mode="guillemets" aria-pressed="false" aria-label="« »">« »</button>
          </span>
        </fieldset>
      </div>
      <button type="button" class="btn btn-ghost min-h-11 self-start bg-transparent px-[18px] text-sm" data-action="inspire"><span class="text-blue-3"><?= icon('sparkle', 17, 1.8) ?></span><?= te('ed.inspire') ?></button>
      <div class="flex flex-col gap-2.5" role="group" aria-labelledby="formats-title">
        <p id="formats-title" class="label">(02) <?= te('ed.format') ?></p>
        <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-labelledby="formats-title" data-formats></div>
      </div>
      <div class="flex flex-col gap-2.5" role="group" aria-labelledby="pages-title">
        <p id="pages-title" class="label">(03) <?= te('ed.pages') ?></p>
        <div class="flex items-center justify-between gap-3">
          <p class="text-[0.9375rem] font-bold" data-pages-count><?= te('ed.pages.one') ?></p>
          <button type="button" class="chip chip-sm min-h-11 px-4" data-action="add-page"><?= icon('plus', 15, 2) ?><?= te('ed.pages.add') ?></button>
        </div>
        <ol class="flex flex-wrap gap-2" data-pages aria-label="<?= te('ed.pages') ?>"></ol>
        <p class="text-xs leading-[1.4] text-muted"><?= te('ed.pages.hint') ?></p>
      </div>
    </div>
  </aside>

  <!-- Template, personalizzazione e segni a mano -->
  <aside class="panel flex flex-col lg:order-3 lg:overflow-hidden lg:border-l lg:border-line" aria-label="<?= te('ed.panel.templates') ?>" data-panel-right <?= $whenIn ?>>
    <div class="hidden flex-none gap-[22px] border-b border-line px-6 pt-[18px] lg:flex" role="tablist" aria-label="<?= te('ed.sheets') ?>">
      <button type="button" role="tab" id="tab-templates" class="tab" aria-selected="true" aria-controls="panel-templates" data-tab="templates"><?= te('ed.panel.templates') ?><span class="dot" aria-hidden="true"></span></button>
      <button type="button" role="tab" id="tab-custom" class="tab" aria-selected="false" aria-controls="panel-custom" tabindex="-1" data-tab="custom"><?= te('ed.panel.custom') ?><span class="dot" aria-hidden="true"></span></button>
      <button type="button" role="tab" id="tab-marks" class="tab" aria-selected="false" aria-controls="panel-marks" tabindex="-1" data-tab="marks"><?= te('ed.panel.marks') ?><span class="dot" aria-hidden="true"></span></button>
    </div>

    <div id="panel-templates" role="tabpanel" aria-labelledby="tab-templates" class="scrollbar-thin relative flex min-h-0 flex-1 flex-col gap-4 px-5 pb-5 pt-4 sm:px-6 lg:overflow-y-auto lg:pb-7 lg:pt-[18px]" data-tabpanel="templates">
      <div class="relative hidden lg:block">
        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 17) ?></span>
        <input type="search" class="field min-h-11 rounded-full py-2 pl-11 pr-4 text-sm" autocomplete="off" placeholder="<?= te('ed.template.search') ?>" aria-label="<?= te('ed.template.search') ?>" data-template-search>
      </div>
      <div class="scrollbar-none -mx-5 flex flex-none gap-2 overflow-x-auto px-5 sm:-mx-6 sm:px-6 lg:mx-0 lg:flex-wrap lg:gap-1.5 lg:px-0" role="group" aria-label="<?= te('tpl.filters') ?>" data-families></div>
      <ul class="grid grid-cols-3 gap-x-3 gap-y-4 sm:grid-cols-4 lg:grid-cols-3" data-templates></ul>
      <p class="text-sm text-muted" data-template-empty hidden><?= te('ed.template.none') ?></p>
    </div>

    <div id="panel-custom" role="tabpanel" aria-labelledby="tab-custom" class="scrollbar-thin relative flex min-h-0 flex-1 flex-col gap-7 px-5 pb-6 pt-5 sm:px-6 lg:overflow-y-auto lg:pb-7 lg:pt-6" data-tabpanel="custom" hidden>
      <fieldset>
        <legend class="label"><?= te('ed.paper') ?></legend>
        <div class="mt-3 grid grid-cols-4 gap-2.5 sm:grid-cols-7 lg:grid-cols-4" data-papers></div>
      </fieldset>
      <fieldset>
        <legend class="label"><?= te('ed.font') ?></legend>
        <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-2" data-fonts></div>
      </fieldset>
      <fieldset>
        <legend class="label"><?= te('ed.ink') ?></legend>
        <div class="mt-3 flex flex-wrap gap-1.5" data-inks></div>
      </fieldset>
      <fieldset>
        <legend class="label"><?= te('ed.pen') ?></legend>
        <div class="mt-3 flex flex-wrap gap-1.5" data-pens></div>
      </fieldset>
      <div class="grid grid-cols-2 gap-5">
        <fieldset>
          <legend class="label"><?= te('ed.align') ?></legend>
          <div class="mt-3 flex gap-1.5" data-aligns></div>
        </fieldset>
        <div>
          <label for="size" class="label"><?= te('ed.size') ?></label>
          <input id="size" type="range" min="60" max="140" step="5" value="100" class="mt-5 w-full accent-blue-2" data-input="size">
        </div>
      </div>
      <fieldset class="flex flex-col gap-3.5 border-t border-line pt-6">
        <legend class="label float-left mb-1 w-full"><?= te('ed.details') ?></legend>
        <label class="flex cursor-pointer items-center justify-between gap-3 text-[0.9375rem] text-soft"><?= te('ed.details.page') ?><input type="checkbox" class="peer sr-only" data-input="pageNumber"><span class="switch"></span></label>
        <label class="flex items-center justify-between gap-3 text-[0.9375rem] text-soft"><?= te('ed.details.pageStart') ?><input type="number" min="1" max="999" class="field w-24 py-1.5 text-right" data-input="pageStart"></label>
        <label class="flex cursor-pointer items-center justify-between gap-3 text-[0.9375rem] text-soft"><?= te('ed.details.head') ?><input type="checkbox" class="peer sr-only" data-input="runningHead"><span class="switch"></span></label>
        <label class="flex cursor-pointer items-center justify-between gap-3 text-[0.9375rem] text-soft"><?= te('ed.details.arrow') ?><input type="checkbox" class="peer sr-only" data-input="arrow"><span class="switch"></span></label>
        <div class="flex flex-col gap-2">
          <label for="handle" class="text-[0.9375rem] text-soft"><?= te('ed.details.handle') ?></label>
          <input id="handle" type="text" class="field" maxlength="40" autocomplete="off" placeholder="<?= te('ed.details.handle.placeholder') ?>" data-input="handle">
        </div>
      </fieldset>
      <div class="flex flex-wrap gap-2 border-t border-line pt-6">
        <button type="button" class="chip chip-sm min-h-11 px-4" data-action="reroll"><?= icon('refresh', 15) ?><?= te('ed.reroll') ?></button>
        <button type="button" class="chip chip-sm min-h-11 px-4" data-action="reset-template"><?= te('ed.resetTemplate') ?></button>
      </div>
      <fieldset class="border-t border-line pt-6">
        <legend class="label float-left w-full"><?= te('ed.quality') ?></legend>
        <div class="clear-left flex gap-2 pt-3" data-quality>
          <button type="button" class="chip chip-sm min-h-11 px-4" data-scale="1" aria-pressed="true"><?= te('ed.quality.standard') ?></button>
          <button type="button" class="chip chip-sm min-h-11 px-4" data-scale="2" aria-pressed="false"><?= te('ed.quality.hd') ?></button>
        </div>
      </fieldset>
    </div>

    <div id="panel-marks" role="tabpanel" aria-labelledby="tab-marks" class="scrollbar-thin relative flex min-h-0 flex-1 flex-col gap-6 px-5 pb-6 pt-5 sm:px-6 lg:overflow-y-auto lg:pb-7 lg:pt-6" data-tabpanel="marks" hidden>
      <p id="marks-hint" class="text-sm leading-normal text-soft"><?= te('ed.marks.hint') ?></p>
      <fieldset>
        <legend class="label"><?= te('ed.tool') ?></legend>
        <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-3" role="radiogroup" aria-label="<?= te('ed.marks') ?>" data-tools></div>
      </fieldset>
      <fieldset data-swatches-group>
        <legend class="label" data-swatches-label><?= te('ed.hl') ?></legend>
        <div class="mt-3 flex flex-wrap gap-1.5" role="radiogroup" aria-label="<?= te('ed.hl') ?>" data-swatches></div>
      </fieldset>
      <div class="flex flex-wrap gap-2 border-t border-line pt-6">
        <button type="button" class="chip chip-sm min-h-11 px-4" data-action="auto-marks"><?= icon('sparkle', 15) ?><?= te('ed.marks.auto') ?></button>
        <button type="button" class="chip chip-sm min-h-11 px-4" data-action="clear-marks"><?= te('ed.marks.clear') ?></button>
      </div>
    </div>
  </aside>

  <!-- Telefono: scaricare resta sempre a portata di pollice -->
  <div class="flex items-center gap-3 px-5 pt-2.5 sm:hidden" data-mobile-actions <?= $whenIn ?>>
    <button type="button" class="btn btn-solid btn-knob min-h-14 flex-1 text-[0.9375rem]" data-action="download"><?= $downloadLabel ?><span class="knob knob-down"><?= icon('download', 18, 2) ?></span></button>
  </div>
</main>

<div class="pointer-events-none fixed inset-x-0 bottom-6 z-[70] flex justify-center px-4" aria-live="polite" data-toasts></div>
<?php
render_account_dialog();
render_pro_dialog($offer);
render_withdraw_dialog();
render_saved_dialog();
?>
<script type="application/json" data-account><?= json_encode(account_state($account), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<?php
render_scripts('editor/main.js', false);
