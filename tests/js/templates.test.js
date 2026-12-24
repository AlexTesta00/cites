// Il catalogo dei template: riferimenti validi, numero allineato alla parte PHP e scene che stanno nel foglio.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { FONTS, FONT_ORDER } from '../../public/assets/js/engine/fonts.js';
import { FORMATS } from '../../public/assets/js/engine/formats.js';
import { HIGHLIGHTERS, INKS, PAPERS, PAPER_CHOICES, PENS } from '../../public/assets/js/engine/palette.js';
import { FAMILIES, TEMPLATES, getTemplate, isDots } from '../../public/assets/js/engine/templates.js';
import { dotsBox, dotsLayout, fitLabel } from '../../public/assets/js/engine/dots.js';
import { createDoc } from '../../public/assets/js/editor/state.js';

test('il numero di template dichiarato in PHP è quello vero', () => {
  const php = readFileSync(new URL('../../public/includes/bootstrap.php', import.meta.url), 'utf8');
  const count = Number(/CITES_TEMPLATE_COUNT = (\d+)/.exec(php)?.[1]);
  assert.equal(count, TEMPLATES.length);
});

test('ogni template ha un id unico, due nomi, una famiglia e risorse che esistono', () => {
  assert.equal(new Set(TEMPLATES.map((t) => t.id)).size, TEMPLATES.length);
  const families = new Set(FAMILIES.map((family) => family.id));
  for (const t of TEMPLATES) {
    assert.ok(t.name.it && t.name.en, t.id);
    assert.ok(families.has(t.family), `${t.id}: famiglia ${t.family}`);
    assert.ok(PAPERS[t.paper], `${t.id}: carta ${t.paper}`);
    assert.ok(FONTS[t.font], `${t.id}: carattere ${t.font}`);
    assert.ok(INKS[t.ink], `${t.id}: inchiostro ${t.ink}`);
    assert.ok(HIGHLIGHTERS[t.hl], `${t.id}: evidenziatore ${t.hl}`);
    assert.ok(PENS[t.pen], `${t.id}: penna ${t.pen}`);
  }
  for (const id of PAPER_CHOICES) assert.ok(PAPERS[id], id);
  for (const id of FONT_ORDER) assert.ok(FONTS[id], id);
});

test('il documento di partenza usa un template che esiste', () => {
  const { template } = createDoc();
  assert.equal(getTemplate(template).id, template);
});

test('Carta e puntini: il testo resta nel foglio (e nella zona sicura delle storie) in ogni formato', () => {
  const parts = { author: 'Autore', work: 'Opera' };
  const scenes = TEMPLATES.filter(isDots);
  assert.equal(scenes.length, 10);
  for (const t of scenes) {
    for (const fmt of Object.values(FORMATS)) {
      for (const row of [false, true]) {
        const name = `${t.id} ${fmt.id} ${row ? 'con' : 'senza'} riga in basso`;
        const g = dotsLayout(t, fmt, row);
        const box = dotsBox(g, t, parts);
        assert.ok(box.x >= 0 && box.x + box.w <= fmt.w, `${name}: larghezza`);
        assert.ok(box.y >= (fmt.safe?.top ?? 0), `${name}: bordo in alto`);
        assert.ok(box.y + box.h <= fmt.h - (fmt.safe?.bottom ?? 0), `${name}: bordo in basso`);
        assert.ok(box.w > fmt.w * 0.25 && box.h > g.em * 5, `${name}: ${Math.round(box.w)}×${Math.round(box.h)} è troppo piccolo`);
        if (row) assert.ok(box.y + box.h <= g.bottom - 1.5 * g.em, `${name}: la riga in basso resta libera`);
      }
    }
  }
});

test('fitLabel: rimpicciolisce fino al minimo, poi accorcia con i puntini', () => {
  // Carattere finto a passo fisso: ogni lettera è larga metà del corpo.
  const widthAt = (text, size) => [...text].length * size * 0.5;
  assert.deepEqual(fitLabel('Dante', 20, 100, 0.5, widthAt), { label: 'Dante', fs: 20, width: 50 });
  const smaller = fitLabel('Dante Alighieri', 20, 120, 0.5, widthAt);
  assert.equal(smaller.label, 'Dante Alighieri');
  assert.equal(smaller.fs, 16);
  const cut = fitLabel('Gli anni di apprendistato di Wilhelm Meister', 20, 100, 0.5, widthAt);
  assert.equal(cut.fs, 10);
  assert.equal(cut.label, 'Gli anni di apprend…');
  assert.ok(cut.width <= 100);
  // Niente spazi o virgole prima dei puntini.
  assert.equal(fitLabel('Libro secondo, capitolo undicesimo', 20, 75, 0.5, widthAt).label, 'Libro secondo…');
});
