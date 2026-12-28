<?php

declare(strict_types=1);

/*
 * Condizioni di vendita del Pro. Le stesse parole arrivano anche nell'email di conferma (vedi includes/PurchaseMail.php).
 */

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/session.php';

render_head([
    'page' => 'terms',
    'title' => t('meta.terms.title'),
    'description' => t('meta.terms.description'),
    // Chi compra le trova dal sito: l'indirizzo di chi vende non deve uscire cercando il suo nome.
    'robots' => 'noindex,follow',
]);
render_header('terms');
render_document('terms', ProOffer::TERMS, ['seller' => Settings::current()->seller()], [
    'withdraw' => '<p class="mt-5"><a class="btn btn-ghost" href="' . e(page_path('create')) . '?recesso=1">' . te('withdraw.open') . '</a></p>',
]);
render_footer();
render_scripts('page.js');
