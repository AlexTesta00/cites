<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/session.php';

$offer = pro_offer(cites_lang());
render_head([
    'page' => 'home',
    'title' => t('meta.home.title'),
    'description' => t('meta.home.description'),
    'offers' => $offer['open'] ? [['@type' => 'Offer', 'name' => 'Cites Pro', 'price' => number_format($offer['launch'] ? ProOffer::LAUNCH : ProOffer::FULL, 2, '.', ''), 'priceCurrency' => 'EUR']] : [],
]);
render_header('home');

$create = page_path('create');
$knob = '<span class="knob">' . icon('arrow-up-right', 18, 2) . '</span>';
$dot = '<span class="text-blue-2">.</span>';
?>
<main id="main" class="overflow-x-clip">

  <!-- (01) Intestazione: griglia, impulsi, sfere, polvere e il mazzo di template in 3D -->
  <section id="inizio" class="relative flex min-h-[min(56.25rem,100svh)] items-center overflow-hidden lg:min-h-[56.25rem]" aria-labelledby="hero-title" data-hero>
    <div class="scene" aria-hidden="true">
      <div class="grid-lines">
        <?php for ($k = 0; $k <= 6; $k++) : ?>
        <span class="grid-line" style="left:<?= round($k * 100 / 6, 3) ?>%;--d:<?= 120 + $k * 75 ?>ms"></span>
        <?php endfor; ?>
        <span class="pulse left-[33.333%]" style="--rest:300px;--d:1.6s;--dur:7.5s"></span>
        <span class="pulse left-[83.333%]" style="--rest:620px;--d:5.2s;--dur:10s"></span>
      </div>
      <span class="big-quote right-[3%] top-[-80px] text-[32rem] lg:top-[-150px] lg:text-[56.25rem]">“</span>
      <span class="sphere float left-[calc(100%-56px)] top-[calc(47%-56px)] size-28"></span>
      <span class="sphere float left-[47%] top-[19%] size-[30px] opacity-90" style="--dur:7s;--d:1s"></span>
      <span class="sphere left-[-66px] top-[calc(62%-40px)] size-20"></span>
      <span class="dot-patch left-[46%] top-[74%] h-24 w-[8.25rem]"></span>
      <div class="dust" data-dust data-seed="7" data-count="120"></div>
      <div class="grain"></div>
    </div>

    <div class="relative z-[2] flex w-full flex-wrap items-center gap-12 px-[6%] pb-[5.625rem] pt-28 lg:pt-[9.375rem]">
      <div class="flex min-w-0 flex-[1_1_35rem] flex-col gap-7">
        <p class="label rise" style="--d:0.1s"><?= te('hero.eyebrow') ?></p>
        <h1 id="hero-title" class="display grow-in text-[clamp(3.375rem,7.2vw,6.75rem)]"><?= te('hero.title.a') ?> <span class="hl-box"><span class="accent"><?= te('hero.title.b') ?></span></span> <?= te('hero.title.c') ?><?= $dot ?></h1>
        <p class="lead rise max-w-[30em] text-balance" style="--d:0.35s"><?= te('hero.lead') ?></p>
        <div class="rise flex max-w-[38.75rem] flex-wrap gap-3.5" style="--d:0.5s">
          <a class="btn btn-solid btn-knob btn-lg flex-[1_1_16.25rem]" href="<?= e($create) ?>" data-transition><?= te('hero.cta') ?><?= $knob ?></a>
          <a class="btn btn-ghost btn-lg flex-[1_1_12.5rem]" href="#come-funziona"><?= te('hero.how') ?></a>
        </div>
        <ul class="label rise flex flex-wrap gap-x-6 gap-y-2.5 tracking-[0.18em]" style="--d:0.65s" aria-label="<?= te('hero.list') ?>">
          <li class="flex items-center gap-[9px]"><span class="dot" aria-hidden="true"></span><?= te('hero.chip.templates') ?></li>
          <li class="flex items-center gap-[9px]"><span class="dot" aria-hidden="true"></span><?= te('hero.chip.carousel') ?></li>
          <li class="flex items-center gap-[9px]"><span class="dot" aria-hidden="true"></span><?= te('hero.chip.png') ?></li>
        </ul>
      </div>

      <div class="relative h-[27rem] min-w-0 flex-[1_1_28.75rem] rise sm:h-[34rem] lg:top-14 lg:h-[40rem]" style="--d:0.3s" role="group" aria-roledescription="<?= te('hero.deck.role') ?>" aria-label="<?= te('hero.deck') ?>" data-deck>
        <div class="float absolute inset-0 [perspective:1600px]" style="--dur:8s">
          <div class="tilt absolute left-1/2 top-1/2 size-0" data-deck-tilt>
            <div class="deck-card" data-deck-card></div>
            <div class="deck-card" data-deck-card></div>
            <div class="deck-card" data-deck-card></div>
          </div>
        </div>
        <div class="callout left-[8%] top-[10%] hidden sm:block" style="--len:150px" aria-hidden="true">
          <p class="callout-label"><?= te('hero.chip.png') ?></p>
        </div>
        <div class="callout left-[70%] top-[88%] hidden sm:block" style="--len:120px" aria-hidden="true">
          <p class="callout-label"><span><?= te('hero.callout.template') ?> · <span data-deck-name></span></span></p>
        </div>
        <div class="absolute bottom-[-6px] right-0 flex items-center gap-3.5">
          <button type="button" class="icon-btn" aria-label="<?= te('carousel.prev') ?>" data-deck-prev><?= icon('chevron-left', 18, 2) ?></button>
          <p class="label tracking-[0.16em]" aria-live="polite"><span class="text-paper" data-deck-index>01</span> / 03</p>
          <button type="button" class="icon-btn" aria-label="<?= te('carousel.next') ?>" data-deck-next><?= icon('chevron-right', 18, 2) ?></button>
        </div>
      </div>
    </div>
  </section>

  <!-- Numeri -->
  <section class="relative z-[2] px-[6%]" aria-label="<?= te('stats.label') ?>">
    <div class="grid grid-cols-2 gap-px border-y border-line bg-line lg:grid-cols-4" data-stats>
      <div class="flex min-w-0 flex-col gap-2.5 bg-night py-7 pr-4 even:pl-4 sm:py-8 sm:pr-7 sm:even:pl-7 lg:pl-7 lg:first:pl-0">
        <p class="label flex items-center gap-[9px]"><span class="dot dot-halo" aria-hidden="true"></span><?= te('stats.live') ?></p>
        <p class="text-[clamp(2.75rem,5vw,4rem)] font-extrabold leading-none tracking-[-0.04em]"><span data-count="people">0</span></p>
        <p class="text-[0.9375rem] font-light leading-[1.4] text-soft sm:text-base" data-people-label data-one="<?= te('stats.people.one') ?>" data-many="<?= te('stats.people') ?>" data-zero="<?= te('stats.people.zero') ?>"><?= te('stats.people') ?></p>
        <p class="text-xs leading-[1.4] text-muted"><?= te('stats.people.note') ?></p>
      </div>
      <div class="flex min-w-0 flex-col gap-2.5 bg-night py-7 pr-4 even:pl-4 sm:py-8 sm:pr-7 sm:even:pl-7 lg:pl-7 lg:first:pl-0">
        <p class="label"><?= te('stats.images.label') ?></p>
        <p class="text-[clamp(2.75rem,5vw,4rem)] font-extrabold leading-none tracking-[-0.04em]"><span data-count="images">0</span></p>
        <p class="text-[0.9375rem] font-light leading-[1.4] text-soft sm:text-base"><?= te('stats.images') ?></p>
        <p class="text-xs leading-[1.4] text-muted"><?= te('stats.images.note') ?></p>
      </div>
      <div class="flex min-w-0 flex-col gap-2.5 bg-night py-7 pr-4 even:pl-4 sm:py-8 sm:pr-7 sm:even:pl-7 lg:pl-7 lg:first:pl-0">
        <p class="label"><?= te('stats.templates.label') ?></p>
        <p class="text-[clamp(2.75rem,5vw,4rem)] font-extrabold leading-none tracking-[-0.04em]"><?= CITES_TEMPLATE_COUNT ?></p>
        <p class="text-[0.9375rem] font-light leading-[1.4] text-soft sm:text-base"><?= te('stats.templates') ?></p>
        <p class="text-xs leading-[1.4] text-muted"><?= te('stats.templates.note') ?></p>
      </div>
      <div class="flex min-w-0 flex-col gap-2.5 bg-night py-7 pr-4 even:pl-4 sm:py-8 sm:pr-7 sm:even:pl-7 lg:pl-7 lg:first:pl-0">
        <p class="label"><?= te('stats.price.label') ?></p>
        <p class="text-[clamp(2.75rem,5vw,4rem)] font-extrabold leading-none tracking-[-0.04em]">0&nbsp;€</p>
        <p class="text-[0.9375rem] font-light leading-[1.4] text-soft sm:text-base"><?= te('stats.price') ?></p>
        <p class="text-xs leading-[1.4] text-muted"><?= te('stats.price.note') ?></p>
      </div>
    </div>
  </section>

  <!-- (02) Template: famiglie e giostra in 3D -->
  <section id="template" class="relative scroll-mt-4 px-[6%] pb-28 pt-28 lg:pb-[7.5rem] lg:pt-[8.75rem]" aria-labelledby="tpl-title">
    <div class="flex flex-wrap items-end justify-between gap-8">
      <div class="flex min-w-0 flex-[1_1_32.5rem] flex-col gap-[18px]">
        <p class="label" data-reveal><?= te('tpl.label') ?></p>
        <h2 id="tpl-title" class="display text-[clamp(2.625rem,5.6vw,5.25rem)]" data-split><?= te('tpl.title') ?><?= $dot ?></h2>
        <p class="lead max-w-[32em]" data-reveal><?= te('tpl.lead') ?></p>
      </div>
      <p aria-hidden="true" class="outline-num hidden text-[clamp(6rem,11vw,10rem)] sm:block" data-reveal>02</p>
    </div>
    <div class="scrollbar-none -mx-[6vw] mt-11 flex gap-2.5 overflow-x-auto px-[6vw] md:mx-0 md:flex-wrap md:px-0" role="group" aria-label="<?= te('tpl.filters') ?>" data-tpl-filters></div>
    <div class="relative mt-10 h-[22rem] touch-pan-y select-none [perspective:1400px] sm:h-[26rem] lg:h-[29.375rem]" role="group" aria-roledescription="<?= te('hero.deck.role') ?>" aria-label="<?= te('tpl.carousel') ?>" data-carousel>
      <div class="absolute left-1/2 top-[30px] size-0 [transform-style:preserve-3d] transition-opacity duration-300" data-carousel-track></div>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-x-8 gap-y-5 border-t border-line pt-[22px]">
      <div class="flex min-w-0 flex-wrap items-baseline gap-x-[18px] gap-y-1">
        <p class="text-[1.875rem] font-extrabold tracking-[-0.03em]" aria-live="polite"><span data-carousel-name></span><?= $dot ?></p>
        <p class="label" data-carousel-family></p>
      </div>
      <div class="flex flex-wrap items-center gap-x-6 gap-y-3.5">
        <div class="flex items-center gap-3.5">
          <button type="button" class="icon-btn bg-transparent" aria-label="<?= te('carousel.prev') ?>" data-carousel-prev><?= icon('chevron-left', 18, 2) ?></button>
          <p class="label tracking-[0.16em]"><span class="text-paper" data-carousel-index>01</span> / <span data-carousel-total><?= CITES_TEMPLATE_COUNT ?></span></p>
          <button type="button" class="icon-btn bg-transparent" aria-label="<?= te('carousel.next') ?>" data-carousel-next><?= icon('chevron-right', 18, 2) ?></button>
        </div>
        <a class="btn btn-solid btn-knob btn-lg w-full text-[0.875rem] sm:w-auto sm:text-[0.96875rem]" href="<?= e($create) ?>" data-transition data-carousel-cta><?= te('tpl.cta') ?><?= $knob ?></a>
      </div>
    </div>
    <noscript><p class="mt-8 text-muted"><?= te('ed.noscript') ?></p></noscript>
  </section>

  <!-- (03) Come funziona -->
  <section id="come-funziona" class="relative scroll-mt-4 border-t border-line px-[6%] py-28 lg:py-[7.5rem]" aria-labelledby="how-title">
    <div class="flex flex-wrap items-end justify-between gap-8">
      <div class="flex min-w-0 flex-[1_1_32.5rem] flex-col gap-[18px]">
        <p class="label" data-reveal><?= te('how.label') ?></p>
        <h2 id="how-title" class="display text-[clamp(2.625rem,5.6vw,5.25rem)]" data-split><?= te('how.title') ?><?= $dot ?></h2>
      </div>
      <p aria-hidden="true" class="outline-num hidden text-[clamp(6rem,11vw,10rem)] sm:block" data-reveal>03</p>
    </div>
    <ol class="mt-14 flex flex-col" data-steps>
      <li class="grid grid-cols-[repeat(auto-fit,minmax(min(18.75rem,100%),1fr))] items-center gap-x-14 gap-y-6 border-t border-line py-10" data-step>
        <div class="flex items-center gap-6">
          <span aria-hidden="true" class="outline-num text-[5.5rem]">01</span>
          <h3 class="text-[clamp(1.875rem,3vw,2.25rem)] font-extrabold leading-[0.98] tracking-[-0.035em]"><?= te('how.1.title') ?></h3>
        </div>
        <p class="max-w-[30em] text-lg font-light leading-normal text-soft"><?= te('how.1.text') ?></p>
        <div aria-hidden="true" class="flex flex-col gap-3">
          <div class="flex min-h-[3.25rem] items-center gap-1 rounded-[14px] border border-line-2 bg-[rgb(242_240_234/0.03)] px-[18px] font-serif text-lg italic"><?= te('how.1.sample') ?><span class="h-[22px] w-0.5 bg-blue-2"></span></div>
          <span class="inline-flex min-h-10 items-center gap-2 self-start rounded-full border border-[rgb(242_240_234/0.4)] px-4 text-[0.8125rem] font-semibold"><span class="text-blue-3"><?= icon('sparkle', 16, 1.8) ?></span><?= te('ed.inspire') ?></span>
        </div>
      </li>
      <li class="grid grid-cols-[repeat(auto-fit,minmax(min(18.75rem,100%),1fr))] items-center gap-x-14 gap-y-6 border-t border-line py-10" data-step>
        <div class="flex items-center gap-6">
          <span aria-hidden="true" class="outline-num text-[5.5rem]">02</span>
          <h3 class="text-[clamp(1.875rem,3vw,2.25rem)] font-extrabold leading-[0.98] tracking-[-0.035em]"><?= te('how.2.title') ?></h3>
        </div>
        <p class="max-w-[30em] text-lg font-light leading-normal text-soft"><?= te('how.2.text') ?></p>
        <div aria-hidden="true" class="flex h-[9.375rem] items-center pl-2 [perspective:900px]" data-mini-cards>
          <div class="mini-card h-[7.5rem] w-24 [transform:rotateY(-22deg)]" data-mini-card="classico"></div>
          <div class="mini-card -ml-[22px] h-[7.5rem] w-24 shadow-[0_20px_40px_-14px_rgb(0_0_0/0.9),0_0_0_2px_var(--color-blue-2)] [transform:rotateY(-22deg)_translateZ(30px)]" data-mini-card="porcellana"></div>
          <div class="mini-card -ml-[22px] h-[7.5rem] w-24 [transform:rotateY(-22deg)]" data-mini-card="polvere"></div>
        </div>
      </li>
      <li class="grid grid-cols-[repeat(auto-fit,minmax(min(18.75rem,100%),1fr))] items-center gap-x-14 gap-y-6 border-y border-line py-10" data-step>
        <div class="flex items-center gap-6">
          <span aria-hidden="true" class="outline-num text-[5.5rem]">03</span>
          <h3 class="text-[clamp(1.875rem,3vw,2.25rem)] font-extrabold leading-[0.98] tracking-[-0.035em]"><?= te('how.3.title') ?></h3>
        </div>
        <p class="max-w-[30em] text-lg font-light leading-normal text-soft"><?= te('how.3.text') ?></p>
        <div aria-hidden="true" class="flex flex-wrap items-center gap-2">
          <span class="inline-flex min-h-10 items-center rounded-full border border-line-3 px-3.5 text-xs font-semibold text-soft"><?= te('how.3.a') ?></span>
          <span class="inline-flex min-h-10 items-center rounded-full bg-paper px-3.5 text-xs font-semibold text-night"><?= te('how.3.b') ?></span>
          <span class="inline-flex min-h-10 items-center rounded-full border border-line-3 px-3.5 text-xs font-semibold text-soft"><?= te('how.3.c') ?></span>
          <span class="inline-flex min-h-10 items-center gap-2.5 rounded-full bg-paper py-1 pl-4 pr-1 text-xs font-bold text-night"><?= te('ed.download') ?><span class="inline-flex size-8 items-center justify-center rounded-full bg-blue text-white"><?= icon('download', 15, 2) ?></span></span>
        </div>
      </li>
    </ol>
  </section>

  <!-- (04) Funzioni -->
  <section id="funzioni" class="relative scroll-mt-4 overflow-hidden px-[6%] py-28 lg:py-[7.5rem]" aria-labelledby="feat-title">
    <span aria-hidden="true" class="sphere sphere-lg bottom-[60px] left-[-70px] size-[16.25rem]"></span>
    <span aria-hidden="true" class="glow-blue right-[12%] top-[13rem] size-[11.25rem]"></span>
    <div class="relative flex flex-wrap items-end justify-between gap-8">
      <div class="flex min-w-0 flex-[1_1_32.5rem] flex-col gap-[18px]">
        <p class="label" data-reveal><?= te('feat.label') ?></p>
        <h2 id="feat-title" class="display text-[clamp(2.625rem,5.6vw,5.25rem)]" data-split><?= te('feat.title') ?><?= $dot ?></h2>
      </div>
      <p aria-hidden="true" class="outline-num hidden text-[clamp(6rem,11vw,10rem)] sm:block" data-reveal>04</p>
    </div>
    <ul class="relative mt-14 grid grid-cols-[repeat(auto-fit,minmax(min(20rem,100%),1fr))] gap-5" data-features>
      <?php
      $features = [
          ['formats', 'feat.formats.title', 'feat.formats.text'],
          ['type', 'feat.fonts.title', 'feat.fonts.text'],
          ['marker', 'feat.marks.title', 'feat.marks.text'],
          ['carousel', 'feat.carousel.title', 'feat.carousel.text'],
          ['link', 'feat.share.title', 'feat.share.text'],
          ['sparkle', 'feat.inspire.title', 'feat.inspire.text'],
      ];
foreach ($features as [$iconName, $title, $text]) :
    ?>
      <li data-feature>
        <article class="glass glass-tilt flex h-full min-h-[13.75rem] flex-col gap-3.5 p-7">
          <span class="text-blue-3"><?= icon($iconName, 28, 1.6) ?></span>
          <h3 class="text-[1.375rem] font-bold tracking-[-0.02em]"><?= te($title) ?></h3>
          <p class="text-base font-light leading-normal text-soft"><?= te($text) ?></p>
        </article>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <!-- (05) Gratis e Pro: la stessa immagine con e senza firma -->
  <section id="pro" class="relative scroll-mt-4 overflow-hidden border-t border-line px-[6%] py-28 lg:py-[7.5rem]" aria-labelledby="plan-title">
    <div class="relative flex flex-wrap items-end justify-between gap-8">
      <div class="flex min-w-0 flex-[1_1_32.5rem] flex-col gap-[18px]">
        <p class="label" data-reveal><?= te('plan.label') ?></p>
        <h2 id="plan-title" class="display text-[clamp(2.625rem,5.6vw,5.25rem)]" data-split><?= te('plan.title') ?><?= $dot ?></h2>
        <p class="lead max-w-[32em]" data-reveal><?= te('plan.lead') ?></p>
      </div>
      <p aria-hidden="true" class="outline-num hidden text-[clamp(6rem,11vw,10rem)] sm:block" data-reveal>05</p>
    </div>
    <?php
    $plans = [
        ['free', t('plan.free'), cites_lang() === 'en' ? '€0' : "0\u{00A0}€", t('plan.free.price'), [t('plan.free.templates'), t('plan.free.tools')], t('plan.free.mark')],
        ['pro', 'Cites Pro', $offer['price'], $offer['launch'] ? t('pro.launch', ['full' => $offer['full'], 'seats' => (string) ProOffer::LAUNCH_SEATS]) : t('pro.once'), [t('pro.point.templates'), t('pro.point.clean'), t('pro.point.once')], ''],
    ];
?>
    <div class="relative mt-14 grid gap-5 lg:grid-cols-2" data-plans>
      <?php foreach ($plans as [$plan, $name, $price, $priceNote, $points, $limit]) : ?>
      <article class="glass flex flex-col overflow-hidden<?= $plan === 'pro' ? ' border-blue-2' : '' ?>" aria-labelledby="plan-<?= $plan ?>" data-plan>
        <div class="plan-image" role="img" aria-label="<?= te("plan.$plan.image") ?>" data-plan-image="<?= $plan ?>"></div>
        <div class="flex flex-1 flex-col gap-6 p-6 sm:p-8">
          <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
            <h3 id="plan-<?= $plan ?>" class="text-[1.375rem] font-bold tracking-[-0.02em]"><?= e($name) ?></h3>
            <p class="text-[2.75rem] font-extrabold leading-none tracking-[-0.04em]"><?= e($price) ?></p>
          </div>
          <ul class="flex flex-col gap-2.5">
            <?php foreach ($points as $point) : ?>
            <li class="flex items-start gap-3 text-base font-light leading-[1.45] text-soft"><span class="mt-0.5 text-blue-3"><?= icon('check', 18, 2.2) ?></span><?= e($point) ?></li>
            <?php endforeach; ?>
            <?php if ($limit !== '') : ?>
            <li class="flex items-start gap-3 text-base font-light leading-[1.45] text-muted"><span class="mt-0.5"><?= icon('minus', 18, 2.2) ?></span><?= e($limit) ?></li>
            <?php endif; ?>
          </ul>
          <div class="mt-auto flex flex-col gap-3.5 border-t border-line pt-6">
            <p class="text-[0.8125rem] leading-[1.45] text-muted"><?= e($priceNote) ?></p>
            <?php if ($plan === 'free') : ?>
            <a class="btn btn-solid btn-knob btn-lg" href="<?= e($create) ?>" data-transition><?= te('plan.free.cta') ?><?= $knob ?></a>
            <?php elseif ($offer['open']) : ?>
            <a class="btn btn-solid btn-knob btn-lg" href="<?= e($create) ?>?pro=1" data-transition><?= te('pro.buy') ?><?= $knob ?></a>
            <?php else : ?>
            <button type="button" class="btn btn-ghost btn-lg" disabled><?= te('pro.soon') ?></button>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- (06) Chiusura: orizzonte blu e nastro di autori -->
  <section id="crea" class="relative flex min-h-[48.75rem] flex-col items-center gap-8 overflow-hidden border-t border-line px-[6%] pt-[8.75rem] text-center" aria-labelledby="cta-title">
    <div class="scene" aria-hidden="true">
      <div class="dust" data-dust data-seed="23" data-count="48" data-y0="4" data-y1="74"></div>
      <div class="horizon-glow top-[300px]"></div>
      <div class="planet top-[640px]"></div>
    </div>
    <p class="label relative" data-reveal><?= te('cta.label') ?></p>
    <h2 id="cta-title" class="display relative text-[clamp(3.5rem,9vw,8.5rem)] leading-[0.92] tracking-[-0.045em]" data-split><?= te('cta.title') ?><?= $dot ?></h2>
    <a class="btn btn-solid btn-knob relative min-h-16 min-w-[min(18.75rem,100%)] pl-[1.625rem] text-base" href="<?= e($create) ?>" data-transition data-reveal><?= te('cta.button') ?><span class="knob size-[3.25rem]"><?= icon('arrow-up-right', 18, 2) ?></span></a>
    <div aria-hidden="true" class="marquee relative mt-[18px] w-full">
      <div class="marquee-track">
        <span class="whitespace-nowrap pr-1 font-serif text-2xl italic text-muted"><?= te('cta.authors') ?></span>
        <span class="whitespace-nowrap pr-1 font-serif text-2xl italic text-muted"><?= te('cta.authors') ?></span>
      </div>
    </div>
  </section>
</main>
<?php
render_footer();
render_scripts('home.js');
