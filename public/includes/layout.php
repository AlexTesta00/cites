<?php

declare(strict_types=1);

/*
 * Pezzi comuni delle pagine: <head>, intestazione, piè di pagina e script.
 */

/** Il marchio: "Cites" con il punto blu. */
function wordmark(string $class = 'text-[1.625rem]'): string
{
    return '<span class="font-extrabold leading-none tracking-[-0.04em] ' . $class . '">Cites<span class="text-blue-2">.</span></span>';
}

/** Selettore della lingua "IT / EN": la lingua attuale è accesa, l'altra è un link. */
function lang_switch(string $page, string $extra = '', bool $keepState = false): string
{
    $current = cites_lang();
    $target = $page === '404' ? 'home' : $page;
    $parts = [];
    foreach (CITES_LANGS as $code) {
        $short = strtoupper($code);
        if ($code === $current) {
            $parts[] = '<span class="text-paper">' . $short . '</span>';
        } else {
            $parts[] = '<a class="inline-flex min-h-11 items-center transition-colors hover:text-paper" href="' . e(page_path($target, $code)) . '" hreflang="' . $code . '" lang="' . $code . '" aria-label="' . te('lang.other') . '"' . ($keepState ? ' data-keep-state' : '') . '>' . $short . '</a>';
        }
    }
    return '<p class="label flex items-center gap-2 tracking-[0.18em] ' . $extra . '">' . implode('<span aria-hidden="true" class="text-faint">/</span>', $parts) . '</p>';
}

/**
 * @param array{page:string,title:string,description:string,canonical?:string,robots?:string,og_title?:string,og_description?:string,viewport?:string,offers?:list<array<string,string>>} $o
 */
function render_head(array $o): void
{
    $lang = cites_lang();
    $page = $o['page'];
    $canonical = $o['canonical'] ?? page_url($page);
    $robots = $o['robots'] ?? 'index,follow';
    $ogTitle = $o['og_title'] ?? $o['title'];
    $ogDescription = $o['og_description'] ?? $o['description'];
    $locale = $lang === 'it' ? 'it_IT' : 'en_US';
    ?><!doctype html>
<html lang="<?= $lang ?>" class="no-js">
<head>
<meta charset="utf-8">
<meta name="viewport" content="<?= e($o['viewport'] ?? 'width=device-width, initial-scale=1, viewport-fit=cover') ?>">
<title><?= e($o['title']) ?></title>
<meta name="description" content="<?= e($o['description']) ?>">
<meta name="robots" content="<?= e($robots) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<?php if (!isset($o['canonical'])) : // 404 e pagina privata: non hanno una versione per lingua ?>
<?php foreach (CITES_LANGS as $alt) : ?>
<link rel="alternate" hreflang="<?= $alt ?>" href="<?= e(page_url($page, $alt)) ?>">
<?php endforeach; ?>
<link rel="alternate" hreflang="x-default" href="<?= e(page_url($page, 'it')) ?>">
<?php endif; ?>
<meta name="theme-color" content="#0b0b0c">
<meta name="color-scheme" content="dark">
<meta name="format-detection" content="telephone=no">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Cites">
<meta property="og:locale" content="<?= $locale ?>">
<meta property="og:title" content="<?= e($ogTitle) ?>">
<meta property="og:description" content="<?= e($ogDescription) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:image" content="<?= e(CITES_SITE_URL . '/assets/img/og.png') ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="<?= te('meta.og.alt') ?>">
<meta name="twitter:card" content="summary_large_image">
<link rel="preload" href="/assets/fonts/montserrat-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script src="<?= asset('js/boot.js') ?>"></script>
<script type="application/ld+json"><?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'WebApplication',
        'name' => 'Cites',
        'url' => CITES_SITE_URL,
        'applicationCategory' => 'DesignApplication',
        'operatingSystem' => 'Web',
        'inLanguage' => ['it', 'en'],
        'offers' => [['@type' => 'Offer', 'name' => t('plan.free'), 'price' => '0', 'priceCurrency' => 'EUR'], ...($o['offers'] ?? [])],
        'author' => ['@type' => 'Person', 'name' => 'Alex Testa', 'url' => CITES_AUTHOR_URL],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
</head>
<body class="min-h-dvh bg-night text-paper" data-page="<?= e($page) ?>">
<a href="#main" class="fixed left-4 top-4 z-[200] -translate-y-24 rounded-full bg-paper px-5 py-3 text-sm font-bold text-night transition focus:translate-y-0"><?= te('skip') ?></a>
<div class="page-curtain" aria-hidden="true"><?= wordmark('text-5xl') ?></div>
<div class="cursor" aria-hidden="true"></div>
<?php
}

function render_header(string $page): void
{
    $isHome = $page === 'home';
    $anchor = static fn (string $id): string => ($isHome ? '' : page_path('home')) . '#' . $id;
    $links = [
        [$isHome ? '#inizio' : page_path('home'), t('nav.start'), $isHome],
        [$anchor('template'), t('nav.templates'), false],
        [$anchor('come-funziona'), t('nav.how'), false],
        [$anchor('funzioni'), t('nav.features'), false],
        [$anchor('pro'), t('nav.plans'), false],
        [page_path('create'), t('nav.editor'), false],
    ];
    $navLinks = static function (string $class) use ($links): void {
        foreach ($links as [$href, $label, $current]) {
            $transition = str_starts_with($href, '#') || str_contains($href, '#') ? '' : ' data-transition';
            echo '<a class="nav-link ' . $class . '" href="' . e($href) . '"' . ($current ? ' aria-current="page"' : '') . $transition . '>' . e($label) . '.</a>';
        }
    };
    ?>
<header class="site-header fixed inset-x-0 top-0 z-50 transition-[background-color,box-shadow,transform] duration-500 lg:absolute" data-header>
  <div class="flex items-center justify-between gap-6 px-[6%] py-2.5 lg:items-start lg:py-[22px]">
    <a href="<?= e(page_path('home')) ?>" class="flex min-h-11 items-baseline gap-3 lg:pt-1.5" aria-label="<?= te('nav.home') ?>" data-magnetic>
      <?= wordmark() ?><span class="label label-sm hidden sm:inline"><?= te('nav.by') ?></span>
    </a>
    <div class="hidden flex-col items-end pt-2 lg:flex">
      <?= lang_switch($page) ?>
      <nav aria-label="<?= te('nav.label') ?>" class="flex flex-col items-end gap-0.5 text-[1.0625rem] font-bold leading-[1.2]">
        <span class="label label-sm mb-1 text-blue-3"><?= te('nav.menu.label') ?></span>
        <?php $navLinks(''); ?>
      </nav>
    </div>
    <div class="flex items-center gap-3 lg:hidden">
      <?= lang_switch($page) ?>
      <button type="button" class="btn btn-ghost min-h-11 gap-2.5 px-4 text-[0.8125rem]" aria-expanded="false" aria-controls="mobile-menu" data-menu-toggle>
        <span class="dot" aria-hidden="true"></span><span aria-hidden="true"><?= te('nav.menu.label') ?></span><span class="sr-only"><?= te('nav.menu') ?></span>
      </button>
    </div>
  </div>
</header>
<div id="mobile-menu" class="fixed inset-0 z-[60] flex flex-col overflow-y-auto bg-night px-[6%] pb-10 pt-2.5 lg:hidden" role="dialog" aria-modal="true" aria-label="<?= te('nav.label') ?>" data-menu hidden>
  <div aria-hidden="true" class="scene">
    <div class="grid-lines"><span class="grid-line left-0"></span><span class="grid-line left-1/2"></span><span class="grid-line left-full"></span></div>
    <span class="sphere float right-[-40px] top-[22%] size-28"></span>
    <div class="grain"></div>
  </div>
  <div class="relative flex items-center justify-between gap-6">
    <a href="<?= e(page_path('home')) ?>" class="flex min-h-11 items-center" aria-label="<?= te('nav.home') ?>"><?= wordmark() ?></a>
    <button type="button" class="btn btn-ghost min-h-11 gap-2 px-4 text-[0.8125rem]" data-menu-close><?= icon('close', 16, 2) ?><?= te('nav.close.short') ?></button>
  </div>
  <nav aria-label="<?= te('nav.label') ?>" class="relative mt-auto flex flex-col items-start gap-1 pt-16 text-[clamp(2.25rem,10vw,3.25rem)] font-extrabold leading-[1.08] tracking-[-0.035em]">
    <span class="label label-sm mb-3 text-blue-3"><?= te('nav.menu.label') ?></span>
    <?php $navLinks(''); ?>
  </nav>
  <div class="relative mt-12 flex flex-wrap items-center justify-between gap-5">
    <?= lang_switch($page) ?>
    <?php if ($page !== 'create') : ?>
    <a class="btn btn-solid btn-knob btn-lg" href="<?= e(page_path('create')) ?>" data-transition><?= te('nav.create') ?><span class="knob"><?= icon('arrow-up-right', 18, 2) ?></span></a>
    <?php endif; ?>
  </div>
</div>
<?php
}

/**
 * Una pagina di solo testo, con i capitoli numerati: privacy e condizioni di vendita.
 *
 * @param string $name inizio delle voci di testo: "$name.title", "$name.intro", "$name.<capitolo>.text"...
 * @param list<string> $sections
 * @param array<string,string> $vars
 * @param array<string,string> $after HTML da aggiungere in fondo a un capitolo
 */
function render_document(string $name, array $sections, array $vars = [], array $after = []): void
{
    ?>
<main id="main" class="overflow-x-clip">
  <section class="relative overflow-hidden" aria-labelledby="doc-title">
    <div class="scene" aria-hidden="true">
      <div class="grid-lines">
        <?php for ($k = 0; $k <= 4; $k++) : ?>
        <span class="grid-line" style="left:<?= $k * 25 ?>%;--d:<?= 120 + $k * 75 ?>ms"></span>
        <?php endfor; ?>
        <span class="pulse left-3/4" style="--rest:180px;--d:1.4s;--dur:8s"></span>
      </div>
      <span class="sphere float right-[9%] top-[38%] size-24"></span>
      <span class="sphere left-[44%] top-[24%] size-[26px] opacity-90" style="--dur:7s;--d:1s"></span>
      <span class="dot-patch left-[60%] top-[66%] h-20 w-28"></span>
      <div class="dust" data-dust data-seed="17" data-count="60"></div>
      <div class="grain"></div>
    </div>
    <div class="relative z-[2] flex flex-col gap-7 px-[6%] pb-16 pt-36 lg:pb-24 lg:pt-48">
      <p class="label rise flex items-center gap-[9px]" style="--d:0.1s"><span class="dot" aria-hidden="true"></span><?= te("$name.updated") ?></p>
      <h1 id="doc-title" class="display grow-in text-[clamp(3.5rem,9vw,8rem)]"><?= te("$name.title") ?><span class="text-blue-2">.</span></h1>
      <p class="lead rise max-w-[28em] text-balance" style="--d:0.35s"><?= te("$name.intro") ?></p>
    </div>
  </section>

  <div class="relative z-[2] px-[6%] pb-20 lg:pb-28">
    <div class="border-t border-line">
      <?php foreach ($sections as $index => $key) : ?>
      <section class="grid gap-3 border-b border-line py-9 md:grid-cols-[minmax(0,12rem)_minmax(0,1fr)] md:gap-10 lg:py-11" aria-labelledby="doc-<?= e($key) ?>" data-reveal>
        <p class="label tracking-[0.16em]" aria-hidden="true">(<?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?>)</p>
        <div>
          <h2 id="doc-<?= e($key) ?>" class="text-[clamp(1.375rem,2.2vw,1.75rem)] font-bold leading-tight tracking-[-0.02em]"><?= te("$name.$key.title", $vars) ?></h2>
          <?php foreach (explode("\n", t("$name.$key.text", $vars)) as $paragraph) : ?>
          <p class="mt-3 max-w-[46rem] leading-relaxed text-soft wrap-anywhere"><?= e($paragraph) ?></p>
          <?php endforeach; ?>
          <?= $after[$key] ?? '' ?>
        </div>
      </section>
      <?php endforeach; ?>
    </div>
  </div>
</main>
<?php
}

function render_footer(): void
{
    $home = page_path('home');
    $siteLinks = [
        [$home . '#template', t('nav.templates')],
        [$home . '#come-funziona', t('nav.how')],
        [$home . '#funzioni', t('nav.features')],
        [$home . '#pro', t('nav.plans')],
    ];
    ?>
<footer class="relative border-t border-line bg-night px-[6%] pb-10 pt-14" data-footer>
  <div class="flex flex-wrap justify-between gap-10">
    <div class="flex max-w-[26.25rem] flex-[1_1_20rem] flex-col gap-3.5">
      <p><?= wordmark() ?></p>
      <p class="text-[0.9375rem] font-light leading-[1.55] text-soft"><?= te('footer.about') ?></p>
    </div>
    <div class="flex flex-wrap gap-x-[4.5rem] gap-y-10">
      <nav aria-label="<?= te('footer.site') ?>" class="flex flex-col items-start gap-1">
        <p class="label label-sm mb-1.5 text-blue-3"><?= te('footer.site') ?></p>
        <?php foreach ($siteLinks as [$href, $label]) : ?>
        <a class="nav-link py-1.5 text-[0.9375rem] font-bold" href="<?= e($href) ?>"><?= e($label) ?>.</a>
        <?php endforeach; ?>
      </nav>
      <nav aria-label="<?= te('footer.project') ?>" class="flex flex-col items-start gap-1">
        <p class="label label-sm mb-1.5 text-blue-3"><?= te('footer.project') ?></p>
        <a class="nav-link py-1.5 text-[0.9375rem] font-bold" href="<?= e(page_path('create')) ?>" data-transition><?= te('footer.create') ?>.</a>
        <a class="nav-link py-1.5 text-[0.9375rem] font-bold" href="<?= e(page_path('privacy')) ?>"><?= te('footer.privacy') ?>.</a>
        <a class="nav-link py-1.5 text-[0.9375rem] font-bold" href="<?= e(page_path('terms')) ?>"><?= te('terms.title') ?>.</a>
      </nav>
    </div>
  </div>
  <div class="label mt-12 flex flex-wrap justify-between gap-x-6 gap-y-3 border-t border-line pt-5 tracking-[0.18em]">
    <span><?= te('footer.free') ?></span>
    <a class="text-paper transition-colors hover:text-white" href="<?= e(CITES_AUTHOR_URL) ?>" rel="noopener"><?= te('footer.by') ?></a>
    <span><?= te('footer.version') ?> <?= e(cites_version()) ?></span>
  </div>
</footer>
<?php
}

/** Script comuni (GSAP, Lenis) più il modulo della pagina. */
function render_scripts(string $module, bool $withLenis = true): void
{
    ?>
<script src="<?= asset('vendor/gsap/gsap.min.js') ?>" defer></script>
<script src="<?= asset('vendor/gsap/ScrollTrigger.min.js') ?>" defer></script>
<script src="<?= asset('vendor/gsap/SplitText.min.js') ?>" defer></script>
<?php if ($withLenis) : ?>
<script src="<?= asset('vendor/lenis/lenis.min.js') ?>" defer></script>
<?php endif; ?>
<script type="module" src="<?= asset('js/' . $module) ?>"></script>
</body>
</html>
<?php
}
