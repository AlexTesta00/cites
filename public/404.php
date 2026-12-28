<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

http_response_code(404);
render_head([
    'page' => '404',
    'title' => t('meta.404.title'),
    'description' => t('nf.text'),
    'canonical' => page_url('home'),
    'robots' => 'noindex,follow',
]);
render_header('404');

$knob = '<span class="knob">' . icon('arrow-up-right', 18, 2) . '</span>';
?>
<main id="main" class="relative flex min-h-[100svh] items-center overflow-hidden">
  <div class="scene" aria-hidden="true">
    <div class="grid-lines">
      <?php for ($k = 0; $k <= 4; $k++) : ?>
      <span class="grid-line" style="left:<?= $k * 25 ?>%;--d:<?= 120 + $k * 75 ?>ms"></span>
      <?php endfor; ?>
      <span class="pulse left-1/4" style="--rest:260px;--d:1.2s;--dur:8s"></span>
      <span class="pulse left-3/4" style="--rest:520px;--d:4.6s;--dur:10s"></span>
    </div>
    <span class="outline-num absolute bottom-[-0.08em] right-[3%] text-[clamp(12rem,34vw,32rem)]">404</span>
    <span class="sphere float right-[14%] top-[20%] size-20"></span>
    <span class="sphere left-[-40px] top-[66%] size-16"></span>
    <span class="dot-patch left-[56%] top-[14%] h-20 w-28"></span>
    <div class="dust" data-dust data-seed="31" data-count="70"></div>
    <div class="grain"></div>
  </div>
  <div class="relative z-[2] flex w-full max-w-[62rem] flex-col gap-7 px-[6%] pb-20 pt-32">
    <p class="label rise flex items-center gap-[9px]" style="--d:0.1s"><span class="dot" aria-hidden="true"></span><?= te('nf.label') ?></p>
    <h1 class="display grow-in text-[clamp(3rem,7vw,6.25rem)]"><?= te('nf.title.a') ?> <span class="accent"><?= te('nf.title.b') ?></span><span class="text-blue-2">.</span></h1>
    <p class="lead rise max-w-[30em] text-balance" style="--d:0.35s"><?= te('nf.text') ?></p>
    <div class="rise flex max-w-[38.75rem] flex-wrap gap-3.5" style="--d:0.5s">
      <a class="btn btn-solid btn-knob btn-lg flex-[1_1_16.25rem]" href="<?= e(page_path('create')) ?>" data-transition><?= te('hero.cta') ?><?= $knob ?></a>
      <a class="btn btn-ghost btn-lg flex-[1_1_12.5rem]" href="<?= e(page_path('home')) ?>"><?= te('nf.home') ?></a>
    </div>
  </div>
</main>
<?php
render_footer();
render_scripts('page.js');
