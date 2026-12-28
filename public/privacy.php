<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

render_head([
    'page' => 'privacy',
    'title' => t('meta.privacy.title'),
    'description' => t('meta.privacy.description'),
]);
render_header('privacy');

$sections = ['who', 'account', 'cookie', 'payment', 'local', 'counter', 'visits', 'links', 'hosting', 'none', 'rights'];
?>
<main id="main" class="overflow-x-clip">
  <section class="relative overflow-hidden" aria-labelledby="privacy-title">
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
      <p class="label rise flex items-center gap-[9px]" style="--d:0.1s"><span class="dot" aria-hidden="true"></span><?= te('privacy.updated') ?></p>
      <h1 id="privacy-title" class="display grow-in text-[clamp(3.5rem,9vw,8rem)]"><?= te('privacy.title') ?><span class="text-blue-2">.</span></h1>
      <p class="lead rise max-w-[28em] text-balance" style="--d:0.35s"><?= te('privacy.intro') ?></p>
    </div>
  </section>

  <div class="relative z-[2] px-[6%] pb-20 lg:pb-28">
    <div class="border-t border-line">
      <?php foreach ($sections as $index => $key) : ?>
      <section class="grid gap-3 border-b border-line py-9 md:grid-cols-[minmax(0,12rem)_minmax(0,1fr)] md:gap-10 lg:py-11" aria-labelledby="privacy-<?= e($key) ?>" data-reveal>
        <p class="label tracking-[0.16em]" aria-hidden="true">(<?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?>)</p>
        <div>
          <h2 id="privacy-<?= e($key) ?>" class="text-[clamp(1.375rem,2.2vw,1.75rem)] font-bold leading-tight tracking-[-0.02em]"><?= te('privacy.' . $key . '.title') ?></h2>
          <p class="mt-3 max-w-[46rem] leading-relaxed text-soft"><?= te('privacy.' . $key . '.text') ?></p>
        </div>
      </section>
      <?php endforeach; ?>
    </div>
  </div>
</main>
<?php
render_footer();
render_scripts('page.js');
