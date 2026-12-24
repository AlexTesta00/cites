// Le statistiche di visita viste dal browser: cosa parte, quando parte e cosa non deve mai partire.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { campaignName, recordTemplate, recordVisit, referrerHost } from '../../public/assets/js/counter.js';

/** Un browser finto: la pagina aperta, da dove si arriva e le richieste inviate. */
function openPage({ url = 'https://cites.alextesta.space/', referrer = '', visible = true } = {}) {
  const page = new EventTarget();
  Object.assign(page, { referrer, visibilityState: visible ? 'visible' : 'hidden', documentElement: { lang: 'it' } });
  const sent = [];
  globalThis.document = page;
  globalThis.window = { location: new URL(url) };
  globalThis.fetch = async (address, options) => {
    sent.push({ address, options, body: JSON.parse(options.body) });
    throw new Error('rete assente');
  };
  const show = (state) => {
    page.visibilityState = state;
    page.dispatchEvent(new Event('visibilitychange'));
  };
  return { sent, show };
}

test('una visita dice solo pagina, lingua e provenienza', () => {
  const { sent } = openPage({ url: 'https://cites.alextesta.space/?da=ig-bio', referrer: 'https://l.instagram.com/?u=https%3A%2F%2Fcites' });
  recordVisit('home');
  assert.equal(sent.length, 1);
  assert.equal(sent[0].address, '/api/visits');
  assert.deepEqual(sent[0].body, { e: 'visit', p: 'home', r: 'l.instagram.com', c: 'ig-bio', l: 'it' });
});

test('la frase di un link condiviso non parte mai, nemmeno come Referer', () => {
  const { sent } = openPage({ url: 'https://cites.alextesta.space/crea?c=jLaMiaFrase', referrer: 'https://cites.alextesta.space/?c=jLaMiaFrase' });
  recordVisit('create');
  recordTemplate('download', 'porcellana');
  assert.deepEqual(sent.map(({ body }) => body), [
    { e: 'visit', p: 'create', r: '', c: '', l: 'it' },
    { e: 'download', t: 'porcellana', l: 'it' },
  ]);
  for (const { options } of sent) assert.equal(options.referrerPolicy, 'origin');
});

test('una scheda aperta in secondo piano conta quando la si guarda, una volta sola', () => {
  const { sent, show } = openPage({ visible: false });
  recordVisit('home');
  assert.equal(sent.length, 0);
  show('visible');
  show('hidden');
  show('visible');
  assert.equal(sent.length, 1);
});

test('referrerHost: solo il nome del sito', () => {
  assert.equal(referrerHost('https://www.alextesta.space/links?x=1', 'cites.alextesta.space'), 'www.alextesta.space');
  assert.equal(referrerHost('android-app://com.instagram.android/', 'cites.alextesta.space'), 'com.instagram.android');
  assert.equal(referrerHost('https://cites.alextesta.space/crea', 'cites.alextesta.space'), '');
  assert.equal(referrerHost('', 'cites.alextesta.space'), '');
});

test('campaignName: il nome nel link, ripulito', () => {
  assert.equal(campaignName('?da=IG-Bio'), 'ig-bio');
  assert.equal(campaignName('?utm_source=chatgpt.com'), 'chatgptcom');
  assert.equal(campaignName(`?da=${'a'.repeat(40)}`), 'a'.repeat(24));
  assert.equal(campaignName('?c=jLaMiaFrase'), '');
});
