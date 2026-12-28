// Account: accesso con il codice di sei cifre, menu dell'account, Pro e recesso. I riquadri sono scritti da includes/members.php.

import { $, $$, finePointer, toast } from '../app.js';
import { lang, t } from '../i18n.js';
import { isInAppBrowser } from './inapp.js';

const ACCOUNT = '/api/account';
const CHECKOUT = '/api/checkout';
// Email in attesa del codice: tornando dalla posta il telefono può aver ricaricato la pagina.
const PENDING = 'cites:login';
const CODE_LIFE = 30 * 60 * 1000;

let account = { signedIn: false };
let changed = () => {};
// Quello che si voleva fare prima di entrare, 'pro' o 'withdraw': dopo l'accesso si riprende da lì.
let wanted = '';

export const isSignedIn = () => account.signedIn === true;
export const hasPro = () => account.pro === true;

/* ---------- Server ---------- */

async function post(url, body) {
  try {
    const response = await fetch(url, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(body),
      // Un link condiviso contiene la frase: l'indirizzo della pagina non deve partire nemmeno come Referer.
      referrerPolicy: 'origin',
    });
    const data = await response.json().catch(() => ({}));
    return response.ok ? data : { error: 'unavailable', ...data };
  } catch {
    return { error: 'network' };
  }
}

async function readAccount() {
  try {
    const response = await fetch(ACCOUNT, { cache: 'no-store', headers: { Accept: 'application/json' }, referrerPolicy: 'origin' });
    return response.ok ? await response.json() : null;
  } catch {
    return null;
  }
}

const ERRORS = ['email', 'code', 'wrong', 'expired', 'wait', 'too_many', 'full', 'mail', 'network'];
function explain({ error, left, seconds }) {
  if (error === 'wrong' && left === 1) return t('in.error.wrong.one');
  return t(`in.error.${ERRORS.includes(error) ? error : 'unavailable'}`, { n: left ?? seconds ?? '' });
}

/* ---------- Finestre ---------- */

export function openDialog(name) {
  const dialog = $(`[data-dialog="${name}"]`);
  if (!dialog || dialog.open) return dialog;
  // Una finestra per volta: dal menu dell'account si passa al Pro.
  $$('dialog[open]').forEach((other) => other.close());
  if (dialog.showModal) dialog.showModal();
  else dialog.setAttribute('open', '');
  dialog.scrollTop = 0;
  return dialog;
}

function initDialogs() {
  $$('[data-dialog]').forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog || event.target.closest('[data-dialog-close]')) dialog.close();
    });
  });
}

/** Il Pro, aperto dal menu o provando a scaricare un template che non è nel gratuito. */
export function openPro({ template = '', onPickFree = null } = {}) {
  const dialog = $('[data-dialog="pro"]');
  const reason = $('[data-pro-reason]', dialog);
  const free = $('[data-pro-free]', dialog);
  free.dataset.text ??= free.textContent;
  reason.textContent = template ? t('pro.reason', { name: template }) : reason.dataset.text;
  free.textContent = onPickFree ? t('pro.pickFree') : free.dataset.text;
  free.onclick = onPickFree;
  openDialog('pro');
}

/** Il recesso, aperto dal menu dell'account o dalle condizioni di vendita. */
export function openWithdraw() {
  if (!isSignedIn()) {
    toast(t('withdraw.signIn'), { timeout: 9000 });
    signInFor('withdraw');
    return;
  }
  const { purchase } = account;
  if (!purchase) {
    toast(t('withdraw.none'), { timeout: 9000 });
    return;
  }
  $('[data-withdraw-contract]').textContent = t('withdraw.purchase', { id: purchase.id, day: day(purchase.at) });
  $('[data-withdraw-receipt]').textContent = account.email;
  $('[data-withdraw-form]').hidden = false;
  $('[data-withdraw-done]').hidden = true;
  openDialog('withdraw');
}

/* ---------- Stato della pagina ---------- */

/** Un giorno in chiaro, in Italia: è lì che si contano i termini del recesso. Per le scadenze anche con il nome del giorno. */
const day = (seconds, weekday) => new Date(seconds * 1000).toLocaleDateString(lang === 'en' ? 'en-GB' : 'it-IT', { weekday, day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Europe/Rome' });

function update(next) {
  account = next;
  const shown = { in: isSignedIn(), out: !isSignedIn(), free: isSignedIn() && !hasPro() };
  $$('[data-when]').forEach((node) => (node.hidden = !shown[node.dataset.when]));
  $('[data-editor]').toggleAttribute('data-locked', !isSignedIn());
  $('[data-me-email]').textContent = account.email ?? '';
  const plan = $('[data-me-plan]');
  plan.textContent = hasPro() ? plan.dataset.pro : plan.dataset.free;
  $('[data-me-upgrade]').hidden = hasPro();
  $$('[data-me-purchase], [data-me-refund]').forEach((node) => (node.hidden = !account.purchase));
  if (account.purchase) $('[data-me-until]').textContent = t('withdraw.until', { day: day(account.purchase.until, 'long') });
  const manage = $('[data-me-manage]');
  manage.hidden = !account.manage;
  if (account.manage) manage.href = account.manage;
}

function change(next) {
  update(next);
  changed();
}

/* ---------- Accesso ---------- */

function setBusy(form, state) {
  form.dataset.busy = state ? 'true' : '';
  form.setAttribute('aria-busy', String(state));
  $('[type="submit"]', form).disabled = state;
}

function showError(form, message = '') {
  const note = $('[role="alert"]', form);
  note.textContent = message;
  note.hidden = !message;
  $('input', form).setAttribute('aria-invalid', String(Boolean(message)));
}

/** Porta al campo per entrare e ricorda che cosa riprendere dopo. */
function signInFor(what) {
  wanted = what;
  $($('[data-login-email]').hidden ? '#login-code' : '#login-email').focus();
}

function initLogin() {
  const emailForm = $('[data-login-email]');
  const codeForm = $('[data-login-code]');
  const emailField = $('input', emailForm);
  const codeField = $('input', codeForm);
  const again = $('[data-login-again]');
  let email = '';
  let timer = 0;

  const remember = (value) => {
    try {
      if (value) sessionStorage.setItem(PENDING, JSON.stringify({ email: value, at: Date.now(), wanted }));
      else sessionStorage.removeItem(PENDING);
    } catch {
      /* niente ripresa dopo un ricaricamento */
    }
  };

  const countdown = (seconds) => {
    clearInterval(timer);
    const end = Date.now() + seconds * 1000;
    const tick = () => {
      const left = Math.ceil((end - Date.now()) / 1000);
      again.disabled = left > 0;
      again.textContent = left > 0 ? t('in.again.wait', { n: left }) : t('in.again');
      if (left <= 0) clearInterval(timer);
    };
    timer = setInterval(tick, 1000);
    tick();
  };

  const askEmail = () => {
    remember('');
    emailForm.hidden = false;
    showError(emailForm);
    emailField.focus();
    codeForm.hidden = true;
  };

  const askCode = (address, { focus = true } = {}) => {
    email = address;
    $('[data-login-address]').textContent = address;
    codeForm.hidden = false;
    codeField.value = '';
    showError(codeForm);
    // Prima il fuoco, poi si nasconde l'altro modulo: così la tastiera del telefono resta aperta.
    if (focus) codeField.focus();
    emailForm.hidden = true;
    // Si riparte dall'alto: l'avviso dello spam deve vedersi anche sui telefoni piccoli.
    codeForm.closest('[data-panel-login]').scrollTop = 0;
  };

  const sendCode = async (form, address) => {
    setBusy(form, true);
    const data = await post(ACCOUNT, { do: 'code', email: address, lang });
    setBusy(form, false);
    // "wait": un codice per questa email è appena partito, si usa quello.
    if (data.error && data.error !== 'wait') {
      showError(form, explain(data));
      return false;
    }
    remember(address);
    countdown(data.seconds ?? 45);
    return true;
  };

  const enter = async () => {
    if (codeForm.dataset.busy) return;
    if (codeField.value.length !== 6) {
      showError(codeForm, t('in.error.code'));
      return;
    }
    setBusy(codeForm, true);
    const data = await post(ACCOUNT, { do: 'enter', email, code: codeField.value });
    setBusy(codeForm, false);
    if (!data.signedIn) {
      codeField.value = '';
      showError(codeForm, explain(data));
      codeField.focus();
      return;
    }
    remember('');
    clearInterval(timer);
    codeField.blur();
    emailForm.hidden = false;
    codeForm.hidden = true;
    change(data);
    if (wanted === 'withdraw') openWithdraw();
    else if (wanted === 'pro' && !hasPro()) openPro();
    else toast(t(hasPro() ? 'in.hello.pro' : 'in.hello'));
    wanted = '';
  };

  emailForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (emailForm.dataset.busy) return;
    const address = emailField.value.trim();
    if (!address || !emailField.checkValidity()) {
      showError(emailForm, t('in.error.email'));
      emailField.focus();
      return;
    }
    if (await sendCode(emailForm, address)) askCode(address);
  });
  codeForm.addEventListener('submit', (event) => {
    event.preventDefault();
    enter();
  });
  codeField.addEventListener('input', () => {
    codeField.value = codeField.value.replace(/\D/g, '').slice(0, 6);
    if (codeField.value.length === 6) enter();
    else if (codeField.value) showError(codeForm);
  });
  again.addEventListener('click', async () => {
    if (await sendCode(codeForm, email)) {
      showError(codeForm);
      codeField.value = '';
      codeField.focus();
      toast(t('in.again.sent'), { timeout: 2800 });
    }
  });
  $('[data-login-back]').addEventListener('click', askEmail);
  $('[data-inapp]').hidden = !isInAppBrowser();

  if (isSignedIn()) return;
  try {
    const pending = JSON.parse(sessionStorage.getItem(PENDING) ?? 'null');
    if (pending?.email && Date.now() - pending.at < CODE_LIFE) {
      wanted ||= pending.wanted ?? '';
      askCode(pending.email, { focus: finePointer });
      countdown(Math.max(0, 45 - (Date.now() - pending.at) / 1000));
      return;
    }
  } catch {
    /* si parte dall'email */
  }
  // Su telefono no: aprirebbe subito la tastiera sopra l'anteprima.
  if (finePointer) emailField.focus();
}

/* ---------- Menu dell'account, acquisto e recesso ---------- */

function initAccountMenu() {
  const dialog = $('[data-dialog="account"]');
  const confirm = $('[data-me-confirm]');
  const ask = $('[data-me-delete]');
  const showConfirm = (state) => {
    confirm.hidden = !state;
    ask.setAttribute('aria-expanded', String(state));
  };
  const finish = async (what, message) => {
    const data = await post(ACCOUNT, { do: what });
    dialog.close();
    if (data.error && data.error !== 'signed_out') {
      toast(explain(data));
      return;
    }
    change({ signedIn: false });
    toast(t(message));
  };
  ask.addEventListener('click', () => showConfirm(confirm.hidden));
  $('[data-me-delete-no]').addEventListener('click', () => showConfirm(false));
  $('[data-me-delete-yes]').addEventListener('click', () => finish('delete', 'me.deleted'));
  $('[data-me-leave]').addEventListener('click', () => finish('leave', 'me.left'));
  $('[data-me-withdraw]').addEventListener('click', openWithdraw);
  dialog.addEventListener('close', () => showConfirm(false));
}

function initPurchase() {
  const buy = $('[data-pro-buy]');
  if (!buy) return; // acquisto non ancora aperto
  const note = $('[data-pro-error]');
  buy.addEventListener('click', async () => {
    if (!isSignedIn()) {
      // Il Pro si lega a un'email: prima si entra.
      $('[data-dialog="pro"]').close();
      signInFor('pro');
      return;
    }
    note.hidden = true;
    buy.disabled = true;
    const data = await post(CHECKOUT, { lang });
    if (data.url) {
      window.location.href = data.url;
      return;
    }
    buy.disabled = false;
    if (data.error === 'already_pro') {
      const fresh = await readAccount();
      if (fresh) change(fresh);
      $('[data-dialog="pro"]').close();
      toast(t('pro.active'));
      return;
    }
    note.textContent = explain(data);
    note.hidden = false;
  });
}

function initWithdraw() {
  const form = $('[data-withdraw-form]');
  const name = $('input', form);
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (form.dataset.busy) return;
    if (!name.value.trim()) {
      showError(form, t('withdraw.error.name'));
      name.focus();
      return;
    }
    setBusy(form, true);
    const { withdrawn, ...next } = await post(ACCOUNT, { do: 'withdraw', payment: account.purchase?.id, name: name.value });
    setBusy(form, false);
    if (!withdrawn) {
      showError(form, next.error === 'closed' ? t('withdraw.error.closed') : explain(next));
      return;
    }
    form.reset();
    form.hidden = true;
    $('[data-withdraw-result]').textContent = t('withdraw.done', { email: next.email, day: day(withdrawn.until, 'long') });
    $('[data-withdraw-done]').hidden = false;
    $('[data-withdraw-done] button').focus();
    change(next);
  });
  name.addEventListener('input', () => showError(form));
  $('[data-dialog="withdraw"]').addEventListener('close', () => showError(form));
  // Quando si apre la tastiera del telefono restano visibili sia il campo sia la conferma.
  window.visualViewport?.addEventListener('resize', () => {
    if (document.activeElement === name) $('[type="submit"]', form).scrollIntoView({ block: 'end' });
  });
}

/** Di ritorno dal pagamento: l'avviso di Whop può metterci qualche secondo. */
export async function waitForPro() {
  toast(t('pro.checking'), { timeout: 6000 });
  for (let i = 0; i < 40 && isSignedIn() && !hasPro(); i += 1) {
    await new Promise((resolve) => setTimeout(resolve, 3000));
    const fresh = await readAccount();
    if (fresh?.pro) change(fresh);
  }
  toast(t(hasPro() ? 'pro.active' : 'pro.late'), { timeout: 9000 });
}

/** @param {() => void} onChange chiamata quando si entra, si esce o arriva il Pro */
export function initAccount(onChange) {
  update(JSON.parse($('[data-account]').textContent));
  changed = onChange;
  initDialogs();
  initLogin();
  initAccountMenu();
  initPurchase();
  initWithdraw();
}
