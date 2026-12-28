// Account gratuito e Pro visti dal browser: quali template sono gratis, dove il download non parte, testi nelle due lingue.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { TEMPLATES, getTemplate, isFree } from '../../public/assets/js/engine/templates.js';
import { isInAppBrowser } from '../../public/assets/js/editor/inapp.js';
import { createDoc } from '../../public/assets/js/editor/state.js';

const read = (path) => readFileSync(new URL(`../../public/${path}`, import.meta.url), 'utf8');

test('i template gratis sono quelli dichiarati in PHP, e chi inizia ne trova uno già scelto', () => {
  const count = Number(/CITES_FREE_COUNT = (\d+)/.exec(read('includes/bootstrap.php'))?.[1]);
  assert.equal(TEMPLATES.filter(isFree).length, count);
  // Un nome sbagliato nell'elenco non farebbe rumore: il template resterebbe nel Pro.
  const listed = /const FREE = new Set\(\[([^\]]+)\]\)/.exec(read('assets/js/engine/templates.js'))[1].match(/'[^']+'/g).map((id) => id.slice(1, -1));
  assert.deepEqual(listed.filter((id) => getTemplate(id).id !== id), []);
  assert.equal(new Set(listed).size, count);
  assert.ok(isFree(getTemplate(createDoc().template)));
  assert.ok(isFree(getTemplate('un-template-che-non-esiste')));
});

test('riconosce i browser interni delle app, e non scambia per app quelli veri', () => {
  const phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko)';
  const android = 'Mozilla/5.0 (Linux; Android 15; Pixel 9';
  const inside = [
    `${phone} Mobile/22B83 Instagram 360.0.0.30.109 (iPhone15,2; iOS 18_1; it_IT; it; scale=3.00; 1179x2556; 670000000)`,
    `${android} Build/AP3A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 Instagram 361.0.0.46.88 Android`,
    `${phone} Mobile/22B83 [FBAN/FBIOS;FBAV/490.0.0.40.103;FBBV/670;FBDV/iPhone15,2]`,
    `${phone} Mobile/22B83 musical_ly_37.2.0 JsSdk/2.0 NetType/WIFI Channel/App Store BytedanceWebview/d8a21c6`,
    `${android} Build/AP3A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36`,
  ];
  const real = [
    `${phone} Version/18.1 Mobile/15E148 Safari/604.1`,
    `${phone} CriOS/131.0.6778.73 Mobile/15E148 Safari/604.1`,
    `${android}) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36`,
    'Mozilla/5.0 (Linux; Android 14; SAMSUNG SM-S921B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/27.0 Chrome/125.0.0.0 Mobile Safari/537.36',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:133.0) Gecko/20100101 Firefox/133.0',
  ];
  for (const agent of inside) assert.equal(isInAppBrowser(agent), true, agent);
  for (const agent of real) assert.equal(isInAppBrowser(agent), false, agent);
});

test('ogni testo usato dagli script esiste in italiano e in inglese', () => {
  const [, italian, english] = /\n {2}it: \{\n([\s\S]+?)\n {2}\},\n {2}en: \{\n([\s\S]+?)\n {2}\},\n/.exec(read('assets/js/i18n.js'));
  const keys = (block) => [...block.matchAll(/^ {4}'([^']+)':/gm)].map((match) => match[1]);
  assert.deepEqual(keys(italian).sort(), keys(english).sort());
  const known = new Set(keys(italian));
  const files = readdirSync(new URL('../../public/assets/js/', import.meta.url), { recursive: true }).filter((file) => file.endsWith('.js'));
  assert.ok(files.length > 15);
  for (const file of files) {
    for (const [, key] of read(`assets/js/${file.replaceAll('\\', '/')}`).matchAll(/\bt\('([a-z]+(?:\.[\w-]+)+)'/g)) assert.ok(known.has(key), `${file}: ${key}`);
  }
});
