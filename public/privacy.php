<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$sections = ['who', 'account', 'cookie', 'payment', 'local', 'counter', 'visits', 'links', 'hosting', 'none', 'rights'];

render_head([
    'page' => 'privacy',
    'title' => t('meta.privacy.title'),
    'description' => t('meta.privacy.description'),
]);
render_header('privacy');
render_document('privacy', $sections);
render_footer();
render_scripts('page.js');
