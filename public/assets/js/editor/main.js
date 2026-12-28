// Editor: testo, template, personalizzazione, segni a mano, anteprima (anche su telefono), esportazione.

import { $, $$, finePointer, hasGsap, initCommon, reduceMotion, toast } from '../app.js';
import { formatNumber, lang, t } from '../i18n.js';
import { recordExport, recordTemplate, recordVisit } from '../counter.js';
import { FORMATS, getFormat } from '../engine/formats.js';
import { FONT_ORDER, FONTS, fontLabel } from '../engine/fonts.js';
import { HIGHLIGHTERS, INKS, PAPER_CHOICES, PAPERS, PENS } from '../engine/palette.js';
import { canvasToBlob, prepareFonts, renderPage, renderToCanvas, resolveSettings } from '../engine/render.js';
import { quotesFor } from '../engine/samples.js';
import { FAMILIES, TEMPLATES, getTemplate, isFree, templateName } from '../engine/templates.js';
import { autoMarks, remapMarks, smarten, tokenize } from '../engine/text.js';
import { randomSeed } from '../engine/random.js';
import { hasPro, initAccount, isSignedIn, openDialog, openPro, openWithdraw, waitForPro } from './account.js';
import { imageUrls, isInAppBrowser } from './inapp.js';
import { History, MAX_PAGES, createDoc, loadSaved, sanitizeDoc, save } from './state.js';
import { decodeDoc, encodeDoc, shareUrl } from './share.js';
import { createZip } from './zip.js';

const editor = $('[data-editor]');
const ui = {
  stage: $('[data-stage]'),
  stageGrid: $('[data-stage-grid]'),
  tilt: $('[data-tilt]'),
  wrap: $('[data-preview-wrap]'),
  device: $('[data-device]'),
  frame: $('[data-preview-frame]'),
  canvas: $('[data-preview]'),
  overlay: $('[data-overlay]'),
  indicator: $('[data-page-indicator]'),
  formats: $('[data-formats]'),
  tools: $('[data-tools]'),
  swatches: $('[data-swatches]'),
  families: $('[data-families]'),
  templates: $('[data-templates]'),
  papers: $('[data-papers]'),
  fonts: $('[data-fonts]'),
  inks: $('[data-inks]'),
  pens: $('[data-pens]'),
  aligns: $('[data-aligns]'),
  pages: $('[data-pages]'),
  quotes: $('[data-quotes]'),
  quality: $('[data-quality]'),
  charCount: $('[data-char-count]'),
  pagesCount: $('[data-pages-count]'),
  templateSearch: $('[data-template-search]'),
  templateEmpty: $('[data-template-empty]'),
  swatchesGroup: $('[data-swatches-group]'),
  swatchesLabel: $('[data-swatches-label]'),
  calloutTemplate: $('[data-callout="template"]'),
  calloutFormat: $('[data-callout="format"]'),
  storyBars: $('[data-story-bars]'),
  feedDots: $('[data-feed-dots]'),
};
const input = (name) => $(`[data-input="${name}"]`);
const action = (name) => $$(`[data-action="${name}"]`);
const desktop = window.matchMedia('(min-width: 1024px)');
const CALLOUT_ROOM = 180;
const pad = (n) => String(n).padStart(2, '0');
const normalize = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

const undoStack = new History();
let doc;
let active = 0;
let tool = 'h';
let showSafe = true;
let phone = false;
let exportScale = 1;
let family = 'all';
let lastResult = null;
let frameSize = { w: 300, h: 375 };
let busy = false;
let sheet = 'text';
let sheetOpen = true;
let composing = false;

/* ---------- Avvio ---------- */

async function start() {
  if (!editor) return;
  recordVisit('create');
  initCommon({ smooth: false });
  const params = new URLSearchParams(window.location.search);
  let loaded = null;
  let restored = false;
  // Nell'indirizzo la citazione arriva da un link condiviso (?c=) o dal browser di un'app (#c=, vedi showSaved).
  const code = params.get('c') ?? new URLSearchParams(window.location.hash.slice(1)).get('c');
  if (code) {
    const shared = await decodeDoc(code);
    if (shared) loaded = sanitizeDoc(shared);
  }
  if (!loaded) {
    const saved = loadSaved();
    if (saved && saved.pages.some((page) => page.text.trim())) {
      loaded = saved;
      restored = true;
    }
  }
  if (!loaded) loaded = createDoc({ text: t('sample.text'), author: t('sample.author'), work: t('sample.work') });
  const template = params.get('t');
  if (template && getTemplate(template).id === template) {
    loaded.template = template;
    loaded.overrides = {};
    loaded.pages.forEach((page) => (page.marks = null));
  }
  const format = params.get('f');
  if (format && FORMATS.some((item) => item.id === format)) loaded.format = format;
  if (!FORMATS.some((item) => item.id === loaded.format)) loaded.format = 'post';
  doc = loaded;
  if (code || ['t', 'f', 'pro', 'recesso'].some((name) => params.has(name))) window.history.replaceState(null, '', window.location.pathname);

  initAccount(accountChanged);
  buildStatic();
  observeThumbnails();
  bindEvents();
  initMobileShell();
  syncAll();
  layoutStage();
  requestRender();
  scheduleThumbnails(60);
  if (params.has('recesso')) openWithdraw();
  else if (params.get('pro') === 'ok' && isSignedIn() && !hasPro()) waitForPro();
  else if (params.has('pro') && !hasPro()) openPro();
  else if (restored && isSignedIn()) toast(t('toast.restored'), { timeout: 3200 });

  // Le dimensioni seguono subito; il disegno a piena risoluzione aspetta che il ridimensionamento
  // (per esempio la tastiera che si apre) si fermi, così il telefono non ridisegna a ogni fotogramma.
  let resizeTimer = 0;
  new ResizeObserver(() => {
    layoutStage();
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(requestRender, 80);
  }).observe(ui.wrap);

  if (hasGsap() && !reduceMotion) {
    window.gsap.from(ui.device, { y: 30, autoAlpha: 0, duration: 0.9, ease: 'expo.out', delay: 0.15 });
  }
  document.documentElement.classList.add('anim-ready');
}

/** Si entra, si esce o arriva il Pro: cambiano le schede dei template e la firma sull'immagine. */
function accountChanged() {
  buildTemplates();
  syncAll();
  filterTemplates();
  layoutStage();
  requestRender();
  if (isSignedIn() && desktop.matches) input('text').focus();
}

/* ---------- Stato ---------- */

const currentPage = () => doc.pages[active] ?? doc.pages[0];
const tokensOf = (text) => tokenize(smarten(text)).tokens;

let editBurst = 0;
function beginEdit() {
  if (!editBurst) undoStack.push(doc);
  clearTimeout(editBurst);
  editBurst = setTimeout(() => (editBurst = 0), 900);
}

function commit({ thumbnails = false, sync = false } = {}) {
  save(doc);
  if (sync) syncAll();
  updateHistoryButtons();
  requestRender();
  if (thumbnails) scheduleThumbnails(thumbnails === true ? 0 : thumbnails);
}

function setOverride(key, value) {
  undoStack.push(doc);
  const template = getTemplate(doc.template);
  if (value === undefined || value === null || value === template[key]) delete doc.overrides[key];
  else doc.overrides[key] = value;
  commit({ sync: true });
}

function ensureManualMarks() {
  const page = currentPage();
  if (!page.marks) page.marks = autoMarks(tokensOf(page.text), getTemplate(doc.template).marks);
  return page.marks;
}

/* ---------- Interfaccia statica ---------- */

const el = (tag, props = {}, children = []) => {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(props)) {
    if (key === 'class') node.className = value;
    else if (key === 'text') node.textContent = value;
    else if (key === 'style') node.setAttribute('style', value);
    else if (key.startsWith('data-') || key.startsWith('aria-') || key === 'role' || key === 'type' || key === 'title' || key === 'tabindex') node.setAttribute(key, value);
    else node[key] = value;
  }
  node.append(...children.filter((child) => child !== null && child !== undefined && child !== false));
  return node;
};

const svg = (inner, size = 18) => {
  const holder = document.createElement('span');
  holder.className = 'inline-flex';
  holder.innerHTML = `<svg aria-hidden="true" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
  return holder;
};

const TOOL_ICONS = {
  h: '<path d="m9 15-5 5h6l2-2"/><path d="m15 3 6 6-9 9-6-6z"/>',
  u: '<path d="M6 4v6a6 6 0 0 0 12 0V4"/><path d="M4 21h16"/>',
  c: '<ellipse cx="12" cy="12" rx="9" ry="7"/>',
  b: '<path d="M8 6h13l-4 12H4z"/>',
  g: '<path d="M3 5h10M8 5v14"/><path d="M14 11h7M17.5 11v8"/>',
  erase: '<path d="m7 21-4-4 10-10 7 7-6 7z"/><path d="M22 21H7"/>',
};
const ALIGN_ICONS = {
  left: '<path d="M4 6h16"/><path d="M4 10h10"/><path d="M4 14h16"/><path d="M4 18h10"/>',
  center: '<path d="M4 6h16"/><path d="M7 10h10"/><path d="M4 14h16"/><path d="M7 18h10"/>',
  right: '<path d="M4 6h16"/><path d="M10 10h10"/><path d="M4 14h16"/><path d="M10 18h10"/>',
  justify: '<path d="M4 6h16"/><path d="M4 10h16"/><path d="M4 14h16"/><path d="M4 18h16"/>',
};

const TOOLS = ['h', 'u', 'c', 'b', 'g', 'erase'];
const COLORED_TOOLS = ['h', 'u', 'c'];
const RING = 'transition group-aria-pressed:ring-2 group-aria-pressed:ring-blue-2 group-aria-pressed:ring-offset-2 group-aria-pressed:ring-offset-night-2';

function buildStatic() {
  ui.formats.replaceChildren(
    ...FORMATS.map((format) =>
      el('button', { type: 'button', class: 'tile', role: 'radio', 'data-format': format.id, 'aria-checked': 'false' }, [
        el('span', { class: 'text-xs font-semibold', text: format.name[lang] }),
        el('span', { class: 'text-[0.625rem] font-semibold tracking-[0.08em] opacity-70', text: format.ratio }),
      ]),
    ),
  );

  ui.tools.replaceChildren(
    ...TOOLS.map((id) =>
      el('button', { type: 'button', class: 'tile min-h-[3.75rem] gap-1', role: 'radio', 'data-tool': id, 'aria-checked': 'false' }, [
        svg(TOOL_ICONS[id], 18),
        el('span', { class: 'text-[0.6875rem] font-semibold leading-tight', text: t(`tool.${id}`) }),
      ]),
    ),
  );

  buildTemplates();

  ui.papers.replaceChildren(
    ...PAPER_CHOICES.map((id) =>
      el('button', { type: 'button', class: 'group flex min-w-0 flex-col items-center gap-1.5 text-[0.6875rem] font-medium leading-tight text-muted aria-pressed:text-paper', 'data-paper': id, 'aria-pressed': 'false' }, [
        el('span', { class: `block aspect-[4/5] w-full rounded-[4px] shadow-[inset_0_0_0_1px_rgb(242_240_234/0.14)] ${RING}`, style: `background:radial-gradient(90% 80% at 45% 40%, ${PAPERS[id].base}, ${PAPERS[id].edge})` }),
        el('span', { class: 'max-w-full truncate', text: PAPERS[id].name[lang] }),
      ]),
    ),
  );

  ui.fonts.replaceChildren(
    ...FONT_ORDER.map((id) => {
      const font = FONTS[id];
      const glyph = font.kind === 'hand' ? '✎' : font.kind === 'type' ? '⌨' : 'Aa';
      return el('button', { type: 'button', class: 'chip min-w-0 justify-between gap-2 px-3.5', 'data-font': id, 'aria-pressed': 'false' }, [
        el('span', { class: 'truncate text-base', style: `font-family:"${font.family}";font-weight:${font.weight}`, text: fontLabel(id, lang) }),
        el('span', { class: 'text-[0.6875rem] opacity-60', 'aria-hidden': 'true', text: glyph }),
      ]);
    }),
  );

  const swatch = (attr, id, color, name) =>
    el('button', { type: 'button', class: 'group inline-flex size-10 items-center justify-center rounded-full', [`data-${attr}`]: id, 'aria-pressed': 'false', title: name, 'aria-label': name }, [
      el('span', { class: `block size-7 rounded-full shadow-[inset_0_0_0_1px_rgb(242_240_234/0.18)] ${RING}`, style: `background:${color}` }),
    ]);
  ui.inks.replaceChildren(...Object.entries(INKS).map(([id, ink]) => swatch('ink', id, ink.color, ink.name[lang])));
  ui.pens.replaceChildren(...Object.entries(PENS).map(([id, pen]) => swatch('pen', id, pen.color, pen.name[lang])));

  ui.aligns.replaceChildren(
    ...['left', 'center', 'right', 'justify'].map((id) => el('button', { type: 'button', class: 'round-chip', 'data-align': id, 'aria-pressed': 'false', 'aria-label': t(`align.${id}`), title: t(`align.${id}`) }, [svg(ALIGN_ICONS[id], 17)])),
  );
  renderSwatches();
}

/** Famiglie e schede dei template. Con l'account gratuito vengono prima quelli gratis; gli altri si provano e hanno l'etichetta "Pro". */
function buildTemplates() {
  const pro = hasPro();
  if (pro && family === 'free') family = 'all';
  const chip = (id, content) => el('button', { type: 'button', class: 'chip chip-sm shrink-0', 'data-family': id, 'aria-pressed': String(id === family) }, content);
  ui.families.replaceChildren(
    chip('all', [t('family.all')]),
    ...(pro ? [] : [chip('free', [t('family.free')]), el('button', { type: 'button', class: 'chip chip-sm chip-pro shrink-0', 'data-action': 'pro', text: 'Cites Pro' })]),
    ...FAMILIES.map((item) => chip(item.id, [item.name[lang], item.isNew ? el('span', { class: 'new-tag', text: t('family.new') }) : null])),
  );

  const list = pro ? TEMPLATES : [...TEMPLATES.filter(isFree), ...TEMPLATES.filter((template) => !isFree(template))];
  ui.templates.replaceChildren(
    ...list.map((template) => {
      const name = templateName(template, lang);
      const locked = !pro && !isFree(template);
      return el('li', { 'data-family-of': template.family, 'data-free': String(isFree(template)), 'data-name': normalize(`${name} ${template.name.it} ${template.name.en ?? ''} ${template.id}`) }, [
        el('button', { type: 'button', class: 'tpl-card group flex w-full flex-col gap-2 text-left', 'data-template-card': template.id, 'aria-pressed': String(template.id === doc.template), 'aria-label': t(locked ? 'template.try' : 'template.use', { name }) }, [
          el('span', { class: 'tpl-thumb relative block aspect-[4/5] overflow-hidden rounded-[3px] bg-night-3' }, [el('canvas', { 'aria-hidden': 'true' }), locked ? el('span', { class: 'pro-tag', 'aria-hidden': 'true', text: 'Pro' }) : null]),
          el('span', { class: 'tpl-name truncate text-[0.6875rem] font-semibold leading-tight', text: name }),
        ]),
      ]);
    }),
  );
  visibleThumbs.clear();
  thumbObserver?.disconnect();
  if (thumbObserver) $$('[data-template-card]').forEach((card) => thumbObserver.observe(card));
}

/** Colori dei segni: evidenziatori o penne a seconda dello strumento (il riquadro blu e la parola grande non ne hanno). */
function renderSwatches() {
  const s = resolveSettings(doc);
  const colored = COLORED_TOOLS.includes(tool);
  ui.swatchesGroup.hidden = !colored;
  if (!colored) return;
  const list = tool === 'h' ? HIGHLIGHTERS : PENS;
  const current = tool === 'h' ? s.hl : s.pen.color;
  const label = t(tool === 'h' ? 'swatch.hl' : 'swatch.pen');
  ui.swatchesLabel.textContent = label;
  ui.swatches.setAttribute('aria-label', label);
  ui.swatches.replaceChildren(
    ...Object.entries(list).map(([id, item]) =>
      el('button', { type: 'button', class: 'group inline-flex size-10 items-center justify-center rounded-full', role: 'radio', 'data-swatch': id, 'aria-checked': String(item.color === current), title: item.name[lang], 'aria-label': item.name[lang] }, [
        el('span', { class: 'block size-7 rounded-full shadow-[inset_0_0_0_1px_rgb(242_240_234/0.18)] transition group-aria-checked:ring-2 group-aria-checked:ring-blue-2 group-aria-checked:ring-offset-2 group-aria-checked:ring-offset-night-2', style: `background:${item.color}` }),
      ]),
    ),
  );
}

/* ---------- Sincronizzazione controlli ---------- */

function syncAll() {
  const page = currentPage();
  const s = resolveSettings(doc);
  const setValue = (name, value) => {
    const field = input(name);
    // Solo se il valore cambia: così il cursore resta dov'è anche nel campo in cui si sta scrivendo.
    if (field && field.value !== value) field.value = value;
  };
  setValue('text', page.text);
  setValue('author', page.author);
  setValue('work', page.work);
  setValue('handle', doc.handle);
  setValue('pageStart', String(doc.pageStart));
  setValue('size', String(doc.overrides.size ?? 100));
  input('showAuthor').checked = doc.showAuthor !== false;
  input('pageNumber').checked = Boolean(s.pageNumber);
  input('runningHead').checked = Boolean(s.runningHead);
  input('arrow').checked = Boolean(s.arrow);
  updateCharCount();

  const pressed = (selector, attr, value) => $$(selector).forEach((node) => node.setAttribute(attr, String(node.dataset[selector.match(/data-([a-z-]+)/)[1].replace(/-([a-z])/g, (_, c) => c.toUpperCase())] === value)));
  pressed('[data-format]', 'aria-checked', doc.format);
  pressed('[data-tool]', 'aria-checked', tool);
  pressed('[data-template-card]', 'aria-pressed', doc.template);
  pressed('[data-paper]', 'aria-pressed', s.paperId);
  pressed('[data-font]', 'aria-pressed', s.fontId);
  pressed('[data-ink]', 'aria-pressed', Object.keys(INKS).find((id) => INKS[id].color === s.ink) ?? '');
  pressed('[data-pen]', 'aria-pressed', Object.keys(PENS).find((id) => PENS[id] === s.pen) ?? '');
  pressed('[data-align]', 'aria-pressed', s.align);
  pressed('[data-quote-mode]', 'aria-pressed', doc.quoteMarks);
  pressed('[data-scale]', 'aria-pressed', String(exportScale));
  $$('[data-family]').forEach((node) => node.setAttribute('aria-pressed', String(node.dataset.family === family)));
  const fmt = getFormat(doc.format);
  action('safe').forEach((node) => {
    node.hidden = doc.format !== 'story' || phone;
    node.setAttribute('aria-pressed', String(showSafe));
  });
  $$('[data-view]').forEach((node) => node.setAttribute('aria-pressed', String((node.dataset.view === 'phone') === phone)));
  const many = doc.pages.length > 1;
  $$('[data-download-label]').forEach((label) => (label.textContent = many ? label.dataset.multi : label.dataset.single));
  ui.indicator.replaceChildren(el('span', { class: 'page-word', text: `${t('page.word')} ` }), el('span', { class: 'text-paper', text: pad(active + 1) }), ` / ${pad(doc.pages.length)}`);
  ui.pagesCount.textContent = many ? t('pages.many', { n: doc.pages.length }) : t('pages.one');
  $$('.tpl-thumb').forEach((node) => (node.style.aspectRatio = `${fmt.w} / ${fmt.h}`));
  $('[data-callout-text]', ui.calloutTemplate).textContent = templateName(getTemplate(doc.template), lang);
  $('[data-callout-text]', ui.calloutFormat).textContent = `PNG · ${fmt.w * exportScale} × ${fmt.h * exportScale}`;
  renderSwatches();
  renderPagesList();
  updateHistoryButtons();
}

function updateCharCount() {
  ui.charCount.textContent = `${currentPage().text.length} / 280`;
}

function updateHistoryButtons() {
  action('undo').forEach((node) => (node.disabled = !undoStack.canUndo));
  action('redo').forEach((node) => (node.disabled = !undoStack.canRedo));
}

function renderPagesList() {
  // Con una sola pagina bastano il conteggio e il pulsante per aggiungerne.
  ui.pages.hidden = doc.pages.length < 2;
  if (ui.pages.hidden) {
    ui.pages.replaceChildren();
    return;
  }
  ui.pages.replaceChildren(
    ...doc.pages.map((page, index) => {
      const label = page.text.trim().split(/\s+/).slice(0, 3).join(' ') || '…';
      const current = index === active;
      return el('li', { class: 'relative' }, [
        el('button', {
          type: 'button',
          class: `flex h-16 w-[3.25rem] flex-col items-center justify-center rounded-[10px] border text-[0.625rem] leading-tight transition-colors ${current ? 'border-paper bg-paper text-night' : 'border-line-3 text-soft hover:border-paper'}`,
          'data-page-index': String(index),
          'aria-current': current ? 'page' : 'false',
          'aria-label': t('page.select', { n: index + 1 }),
          title: label,
        }, [el('span', { class: 'font-serif text-xl italic leading-none', text: String(index + 1) }), el('span', { class: 'mt-1 line-clamp-1 w-full px-1 text-center opacity-70', text: label })]),
        current ? el('button', { type: 'button', class: 'absolute -right-2 -top-2 inline-flex size-6 items-center justify-center rounded-full border border-line-3 bg-night-2 text-paper', 'data-remove-page': String(index), 'aria-label': t('page.remove', { n: index + 1 }) }, [svg('<path d="M6 6l12 12"/><path d="M18 6 6 18"/>', 12)]) : null,
      ]);
    }),
  );
}

/* ---------- Anteprima ---------- */

function layoutStage() {
  const fmt = getFormat(doc.format);
  const style = getComputedStyle(ui.wrap);
  const availW = Math.max(120, ui.wrap.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight));
  const availH = Math.max(48, ui.wrap.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom));
  const story = fmt.id === 'story';
  ui.device.classList.toggle('is-phone', phone);
  ui.device.classList.toggle('is-story', phone && story);
  ui.device.classList.toggle('is-feed', phone && !story);
  // Su computer, a destra del foglio restano i richiami (template e misura), come nel design:
  // se non c'è spazio il foglio si stringe un po' e si sposta a sinistra, ma mai sotto il 70%.
  let reserve = 0;
  let callouts = false;
  if (!phone) {
    let k = Math.min(availW / fmt.w, availH / fmt.h);
    if (desktop.matches) {
      if ((availW - fmt.w * k) / 2 >= CALLOUT_ROOM) callouts = true;
      else {
        const narrow = Math.min((availW - CALLOUT_ROOM - 24) / fmt.w, availH / fmt.h);
        if (narrow >= k * 0.7) {
          k = narrow;
          reserve = CALLOUT_ROOM;
          callouts = true;
        }
      }
    }
    frameSize = { w: Math.floor(fmt.w * k), h: Math.floor(fmt.h * k) };
    Object.assign(ui.device.style, { width: `${frameSize.w}px`, height: `${frameSize.h}px` });
  } else {
    const phoneH = Math.min(availH, availW * (19.5 / 9));
    const phoneW = phoneH * (9 / 19.5);
    const bezel = phoneW * 0.034;
    const screenW = phoneW - bezel * 2;
    const screenH = phoneH - bezel * 2;
    const unit = screenW / 390;
    const statusH = 44 * unit;
    ui.device.style.setProperty('--bezel', `${bezel}px`);
    ui.device.style.setProperty('--device-radius', `${phoneW * 0.14}px`);
    ui.device.style.setProperty('--screen-radius', `${screenW * 0.12}px`);
    ui.device.style.setProperty('--status-h', `${statusH}px`);
    ui.device.style.setProperty('--ui', `${unit}px`);
    Object.assign(ui.device.style, { width: `${phoneW}px`, height: `${phoneH}px` });
    if (story) {
      let w = screenW;
      let h = (w * fmt.h) / fmt.w;
      const maxH = screenH - statusH - 64 * unit;
      if (h > maxH) {
        h = maxH;
        w = (h * fmt.w) / fmt.h;
      }
      frameSize = { w: Math.floor(w), h: Math.floor(h) };
    } else {
      let w = screenW;
      let h = (w * fmt.h) / fmt.w;
      const maxH = screenH - statusH - 52 * unit - 96 * unit;
      if (h > maxH) {
        h = maxH;
        w = (h * fmt.w) / fmt.h;
      }
      frameSize = { w: Math.floor(w), h: Math.floor(h) };
    }
  }
  Object.assign(ui.frame.style, { width: `${frameSize.w}px`, height: `${frameSize.h}px`, marginInline: 'auto' });

  ui.tilt.parentElement.style.marginRight = reserve ? `${reserve}px` : '';

  const left = parseFloat(style.paddingLeft) + (availW - frameSize.w - reserve) / 2;
  const top = parseFloat(style.paddingTop) + (availH - frameSize.h) / 2;
  const show = callouts && frameSize.h >= 260;
  for (const [node, k] of [[ui.calloutTemplate, 0.12], [ui.calloutFormat, 0.86]]) {
    node.classList.toggle('hidden', !show);
    if (show) Object.assign(node.style, { left: `${Math.round(left + frameSize.w)}px`, top: `${Math.round(top + frameSize.h * k)}px` });
  }
}

/** Il foglio segue il mouse inclinandosi appena; sopra il foglio torna dritto, così i segni cadono dove si clicca. */
function bindTilt() {
  if (!finePointer || reduceMotion) return;
  const set = (rx, ry) => {
    ui.tilt.style.setProperty('--rx', `${rx}deg`);
    ui.tilt.style.setProperty('--ry', `${ry}deg`);
  };
  ui.stage.addEventListener('pointermove', (event) => {
    if (event.pointerType !== 'mouse') return;
    if (phone || ui.frame.contains(event.target)) {
      set(0, 0);
      return;
    }
    const rect = ui.stage.getBoundingClientRect();
    const ry = ((event.clientX - rect.left) / rect.width - 0.5) * 8;
    const rx = -((event.clientY - rect.top) / rect.height - 0.5) * 6;
    set(rx.toFixed(2), ry.toFixed(2));
  });
  ui.stage.addEventListener('pointerleave', () => set(0, 0));
}

let renderQueued = false;
function requestRender() {
  if (renderQueued) return;
  renderQueued = true;
  requestAnimationFrame(async () => {
    renderQueued = false;
    try {
      await prepareFonts(doc);
    } catch {
      /* si disegna con i caratteri di riserva */
    }
    drawPreview();
  });
}

function drawPreview() {
  const fmt = getFormat(doc.format);
  const dpr = Math.min(2, window.devicePixelRatio || 1);
  const scale = (frameSize.w * dpr) / fmt.w;
  const w = Math.round(fmt.w * scale);
  const h = Math.round(fmt.h * scale);
  if (ui.canvas.width !== w || ui.canvas.height !== h) {
    ui.canvas.width = w;
    ui.canvas.height = h;
    ui.overlay.width = w;
    ui.overlay.height = h;
  }
  const ctx = ui.canvas.getContext('2d');
  lastResult = renderPage(ctx, doc, active, { scale, lang, total: doc.pages.length, clean: hasPro() });
  drawOverlay();
  updatePhoneChrome();
}

function toCanvasPoint(word, geo, x, y) {
  const lx = x - geo.w / 2;
  const ly = y - geo.h / 2;
  const cos = Math.cos(geo.angle);
  const sin = Math.sin(geo.angle);
  return { x: geo.cx + lx * cos - ly * sin, y: geo.cy + lx * sin + ly * cos };
}

function drawOverlay(hoverIndex = -1) {
  const ctx = ui.overlay.getContext('2d');
  ctx.setTransform(1, 0, 0, 1, 0, 0);
  ctx.clearRect(0, 0, ui.overlay.width, ui.overlay.height);
  if (!lastResult) return;
  const fmt = getFormat(doc.format);
  const scale = lastResult.scale;
  ctx.setTransform(scale, 0, 0, scale, 0, 0);
  if (fmt.safe && showSafe && !phone) {
    ctx.fillStyle = 'rgba(46,98,255,0.16)';
    ctx.fillRect(0, 0, fmt.w, fmt.safe.top);
    ctx.fillRect(0, fmt.h - fmt.safe.bottom, fmt.w, fmt.safe.bottom);
    ctx.strokeStyle = 'rgba(111,150,255,0.85)';
    ctx.lineWidth = 2 / scale;
    ctx.setLineDash([12, 10]);
    ctx.beginPath();
    ctx.moveTo(0, fmt.safe.top);
    ctx.lineTo(fmt.w, fmt.safe.top);
    ctx.moveTo(0, fmt.h - fmt.safe.bottom);
    ctx.lineTo(fmt.w, fmt.h - fmt.safe.bottom);
    ctx.stroke();
    ctx.setLineDash([]);
  }
  if (hoverIndex >= 0) {
    const word = lastResult.words.find((item) => item.index === hoverIndex);
    if (word) {
      const corners = [
        toCanvasPoint(word, lastResult.geo, word.x, word.y),
        toCanvasPoint(word, lastResult.geo, word.x + word.w, word.y),
        toCanvasPoint(word, lastResult.geo, word.x + word.w, word.y + word.h),
        toCanvasPoint(word, lastResult.geo, word.x, word.y + word.h),
      ];
      ctx.strokeStyle = PAPERS[resolveSettings(doc).paperId]?.dark ? 'rgba(242,240,234,0.6)' : 'rgba(11,11,12,0.55)';
      ctx.lineWidth = 2 / scale;
      ctx.setLineDash([6, 6]);
      ctx.beginPath();
      corners.forEach((point, i) => (i ? ctx.lineTo(point.x, point.y) : ctx.moveTo(point.x, point.y)));
      ctx.closePath();
      ctx.stroke();
      ctx.setLineDash([]);
    }
  }
}

function updatePhoneChrome() {
  if (!phone) return;
  const handle = (doc.handle || t('phone.handle')).replace(/^@/, '');
  $$('[data-phone-handle]').forEach((node) => (node.textContent = handle));
  $$('[data-phone-now]').forEach((node) => (node.textContent = t('phone.now')));
  $$('[data-phone-reply]').forEach((node) => (node.textContent = t('phone.reply')));
  const caption = smarten(currentPage().text).replace(/\n/g, ' ');
  $$('[data-phone-caption]').forEach((node) => (node.textContent = caption.length > 90 ? `${caption.slice(0, 90)}… ${t('phone.more')}` : caption));
  ui.storyBars.replaceChildren(...doc.pages.map((_, i) => el('span', {}, [el('i', { style: `--fill:${i < active ? 100 : i === active ? 45 : 0}%` })])));
  ui.feedDots.replaceChildren(...(doc.pages.length > 1 ? doc.pages.map((_, i) => el('i', i === active ? { 'data-on': '' } : {})) : []));
}

/* ---------- Segni con il puntatore ---------- */

function hitTest(event) {
  if (!lastResult) return -1;
  const rect = ui.canvas.getBoundingClientRect();
  const fmt = getFormat(doc.format);
  const x = ((event.clientX - rect.left) / rect.width) * fmt.w;
  const y = ((event.clientY - rect.top) / rect.height) * fmt.h;
  const { geo } = lastResult;
  const dx = x - geo.cx;
  const dy = y - geo.cy;
  const cos = Math.cos(-geo.angle);
  const sin = Math.sin(-geo.angle);
  const lx = dx * cos - dy * sin + geo.w / 2;
  const ly = dx * sin + dy * cos + geo.h / 2;
  const hit = lastResult.words.find((word) => lx >= word.x && lx <= word.x + word.w && ly >= word.y && ly <= word.y + word.h);
  return hit ? hit.index : -1;
}

let stroke = null;
function applyStroke(index) {
  if (index < 0 || stroke.touched.has(index)) return;
  stroke.touched.add(index);
  const marks = ensureManualMarks();
  const flags = marks[index] ?? '';
  let next = flags;
  if (stroke.mode === 'erase') next = '';
  else if (stroke.mode === 'add' && !flags.includes(tool)) next = flags + tool;
  else if (stroke.mode === 'remove') next = flags.replace(tool, '');
  if (next) marks[index] = next;
  else delete marks[index];
  requestRender();
}

function bindPointer() {
  const canvas = ui.canvas;
  canvas.addEventListener('pointerdown', (event) => {
    if (!event.isPrimary || !isSignedIn()) return;
    // Con la tastiera aperta, toccare l'anteprima chiude la tastiera invece di segnare parole.
    if (composing) {
      document.activeElement?.blur?.();
      return;
    }
    const index = hitTest(event);
    if (index < 0) return;
    event.preventDefault();
    canvas.setPointerCapture(event.pointerId);
    undoStack.push(doc);
    const marks = ensureManualMarks();
    const has = (marks[index] ?? '').includes(tool);
    stroke = { mode: tool === 'erase' ? 'erase' : has ? 'remove' : 'add', touched: new Set() };
    applyStroke(index);
  });
  canvas.addEventListener('pointermove', (event) => {
    if (!isSignedIn()) return;
    const index = hitTest(event);
    canvas.style.cursor = index >= 0 ? 'pointer' : '';
    if (stroke) applyStroke(index);
    else if (event.pointerType === 'mouse') drawOverlay(index);
  });
  const end = () => {
    if (!stroke) return;
    stroke = null;
    commit({ thumbnails: false });
  };
  canvas.addEventListener('pointerup', end);
  canvas.addEventListener('pointercancel', end);
  canvas.addEventListener('pointerleave', () => {
    if (!stroke) drawOverlay();
  });
}

/* ---------- Miniature dei template ---------- */

// Ogni miniatura ricorda la versione del contenuto con cui è stata disegnata: si ridisegnano
// solo quelle vecchie, prima quelle a schermo, e mai mentre si scrive con la tastiera aperta.
let thumbTimer = 0;
let thumbToken = 0;
let thumbVersion = 0;
let thumbsWaiting = false;
let thumbObserver = null;
const visibleThumbs = new Set();

/** Il contenuto delle miniature è cambiato: vanno ridisegnate. */
function scheduleThumbnails(delay = 0) {
  thumbVersion += 1;
  queueThumbnails(delay);
}

/** Disegna le miniature non aggiornate (per esempio quelle appena comparse). */
function queueThumbnails(delay = 0) {
  clearTimeout(thumbTimer);
  thumbTimer = setTimeout(renderThumbnails, delay);
}

function observeThumbnails() {
  if (!('IntersectionObserver' in window)) return;
  thumbObserver = new IntersectionObserver(
    (entries) => {
      let stale = false;
      for (const entry of entries) {
        if (entry.isIntersecting) {
          visibleThumbs.add(entry.target);
          if (entry.target.dataset.version !== String(thumbVersion)) stale = true;
        } else {
          visibleThumbs.delete(entry.target);
        }
      }
      if (stale) queueThumbnails(40);
    },
    { rootMargin: '200px 0px' },
  );
  $$('[data-template-card]').forEach((card) => thumbObserver.observe(card));
}

const idle = () => new Promise((resolve) => (window.requestIdleCallback ? window.requestIdleCallback(() => resolve(), { timeout: 120 }) : setTimeout(resolve, 16)));

async function renderThumbnails() {
  if (composing) {
    thumbsWaiting = true;
    return;
  }
  thumbsWaiting = false;
  const token = ++thumbToken;
  const version = thumbVersion;
  const fmt = getFormat(doc.format);
  const page = currentPage();
  // Solo le schede nel pannello aperto (con il pannello chiuso offsetParent è null).
  const shown = $$('[data-template-card]').filter((card) => card.offsetParent !== null);
  const onScreen = thumbObserver ? shown.filter((card) => visibleThumbs.has(card)) : [];
  const queue = [...onScreen, ...shown.filter((card) => !onScreen.includes(card))].filter((card) => card.dataset.version !== String(version));
  const dpr = Math.min(2, window.devicePixelRatio || 1);
  for (const card of queue) {
    if (token !== thumbToken || version !== thumbVersion) return;
    if (composing) {
      thumbsWaiting = true;
      return;
    }
    const canvas = card.querySelector('canvas');
    const width = canvas.parentElement.clientWidth || 150;
    const scale = (width * dpr) / fmt.w;
    const thumbDoc = { ...doc, template: card.dataset.templateCard, overrides: {}, pages: [{ ...page, marks: null }] };
    try {
      await prepareFonts(thumbDoc);
    } catch {
      /* caratteri di riserva */
    }
    if (token !== thumbToken || version !== thumbVersion) return;
    canvas.width = Math.round(fmt.w * scale);
    canvas.height = Math.round(fmt.h * scale);
    renderPage(canvas.getContext('2d'), thumbDoc, 0, { scale, lang, total: 1, clean: true });
    card.dataset.version = String(version);
    if (!card.classList.contains('is-ready')) {
      card.classList.add('is-ready');
      if (hasGsap() && !reduceMotion) window.gsap.from(canvas, { autoAlpha: 0, duration: 0.5, ease: 'power2.out' });
    }
    await idle();
  }
}

/* ---------- Esportazione ---------- */

function slug(text) {
  return (
    smarten(text)
      .normalize('NFD')
      .replace(/[̀-ͯ]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .split('-')
      .slice(0, 5)
      .join('-') || 'citazione'
  );
}

/** Con l'account gratuito i template Pro si provano quanto si vuole, ma per scaricarli serve il Pro. */
function needsPro() {
  const template = getTemplate(doc.template);
  if (hasPro() || isFree(template)) return false;
  openPro({
    template: templateName(template, lang),
    onPickFree: () => {
      family = 'free';
      if (ui.templateSearch) ui.templateSearch.value = '';
      openSheet('templates');
      filterTemplates();
      ui.templates.scrollLeft = 0; // su telefono scorrono di lato
      ui.templates.closest('[data-tabpanel]').scrollTop = 0;
    },
  });
  return true;
}

async function exportFiles() {
  await prepareFonts(doc);
  const fmt = getFormat(doc.format);
  const files = [];
  for (let i = 0; i < doc.pages.length; i += 1) {
    const { canvas } = renderToCanvas(doc, i, { scale: exportScale, lang, clean: hasPro() });
    const blob = await canvasToBlob(canvas, 'image/png');
    const number = doc.pages.length > 1 ? `-${String(i + 1).padStart(2, '0')}` : '';
    files.push({ name: `cites-${slug(doc.pages[i].text)}-${fmt.ratio.replace(':', 'x')}${number}.png`, blob });
  }
  return files;
}

function saveBlob(blob, name) {
  const url = URL.createObjectURL(blob);
  const link = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}

function setBusy(state) {
  busy = state;
  action('download').forEach((node) => {
    node.disabled = state;
    node.setAttribute('aria-busy', String(state));
  });
}

async function countExport(pages, how) {
  recordTemplate(how, doc.template);
  return recordExport(pages);
}

async function afterExport(pages, how) {
  const totals = await countExport(pages, how);
  if (pages > 1) toast(t('toast.zip', { n: pages }));
  else toast(totals ? t('toast.downloaded', { n: formatNumber(totals.images) }) : t('toast.downloadedPlain'));
}

/** Nei browser delle app il download di solito non parte: le immagini si mostrano, pronte da tenere premute o condividere. */
async function showSaved(files) {
  const dialog = $('[data-dialog="saved"]');
  const holder = $('[data-saved-images]', dialog);
  const urls = await imageUrls(files);
  const width = urls.length > 1 ? 'w-[72%]' : 'mx-auto w-full max-w-[17rem]';
  holder.replaceChildren(...urls.map((src, i) => el('img', { class: `block h-auto shrink-0 snap-center rounded-[3px] ${width}`, src, alt: t('save.alt', { n: i + 1 }) })));
  dialog.addEventListener('close', () => {
    holder.replaceChildren();
    urls.filter((url) => url.startsWith('blob:')).forEach((url) => URL.revokeObjectURL(url));
  }, { once: true });
  const shared = files.map((file) => new File([file.blob], file.name, { type: 'image/png' }));
  const button = $('[data-saved-share]', dialog);
  button.hidden = !navigator.canShare?.({ files: shared });
  button.onclick = () => navigator.share({ files: shared, title: 'Cites' }).catch(() => {});
  // Aprendo la pagina nel browser vero la citazione viene con sé. Dopo il # non arriva al server.
  window.history.replaceState(null, '', `#c=${await encodeDoc(doc)}`);
  openDialog('saved');
}

async function download() {
  if (busy || needsPro()) return;
  setBusy(true);
  try {
    const files = await exportFiles();
    if (isInAppBrowser()) {
      await showSaved(files);
      await countExport(files.length, 'download');
      return;
    }
    if (files.length === 1) {
      saveBlob(files[0].blob, files[0].name);
    } else {
      const entries = await Promise.all(files.map(async (file) => ({ name: file.name, data: new Uint8Array(await file.blob.arrayBuffer()) })));
      saveBlob(new Blob([createZip(entries)], { type: 'application/zip' }), lang === 'en' ? 'cites-carousel.zip' : 'cites-carosello.zip');
    }
    burst();
    await afterExport(files.length, 'download');
  } catch (error) {
    console.error(error);
    toast(t('toast.error'));
  } finally {
    setBusy(false);
  }
}

let prepared = null;
async function prepareShare() {
  prepared = exportFiles().then((files) => files.map((file) => new File([file.blob], file.name, { type: 'image/png' })));
  return prepared;
}

async function share() {
  if (needsPro()) return;
  try {
    const files = await (prepared ?? prepareShare());
    prepared = null;
    if (navigator.canShare?.({ files })) {
      await navigator.share({ files, title: 'Cites' });
      await afterExport(files.length, 'share');
    } else {
      await copyLink();
    }
  } catch (error) {
    prepared = null;
    if (error?.name !== 'AbortError') await copyLink();
  }
}

async function copyLink() {
  const url = await shareUrl(doc, window.location.pathname);
  try {
    await navigator.clipboard.writeText(url);
    toast(t('toast.link'));
  } catch {
    toast(t('toast.linkFail', { url }), { timeout: 9000 });
  }
}

/** Piccolo scoppio di coriandoli di carta attorno al pulsante di download. */
function burst() {
  if (!hasGsap() || reduceMotion) return;
  const button = action('download').find((node) => node.offsetParent !== null);
  if (!button) return;
  const rect = button.getBoundingClientRect();
  const colors = ['#2e62ff', '#f2f0ea', '#6f96ff', '#0a47ff'];
  for (let i = 0; i < 18; i += 1) {
    const bit = el('span', { class: 'pointer-events-none fixed z-[70] block rounded-[2px]', style: `left:${rect.left + rect.width / 2}px;top:${rect.top + rect.height / 2}px;width:${6 + Math.random() * 6}px;height:${4 + Math.random() * 5}px;background:${colors[i % colors.length]}` });
    document.body.append(bit);
    window.gsap.to(bit, {
      x: (Math.random() - 0.5) * 220,
      y: 40 + Math.random() * 160,
      rotation: (Math.random() - 0.5) * 540,
      autoAlpha: 0,
      duration: 1 + Math.random() * 0.6,
      ease: 'power2.out',
      onComplete: () => bit.remove(),
    });
  }
}

/* ---------- Eventi ---------- */

function flashPreview() {
  if (!hasGsap() || reduceMotion) return;
  window.gsap.fromTo(ui.frame, { scale: 0.975, autoAlpha: 0.65 }, { scale: 1, autoAlpha: 1, duration: 0.55, ease: 'expo.out' });
}

/** Cambio di template: il foglio vecchio vola verso chi guarda, il nuovo arriva da dietro la griglia. */
function flyThrough() {
  if (!hasGsap() || reduceMotion || phone || !ui.canvas.width) {
    flashPreview();
    return;
  }
  const { gsap } = window;
  const ghost = el('canvas', { class: 'ghost-frame', 'aria-hidden': 'true', style: `left:0;top:0;width:${frameSize.w}px;height:${frameSize.h}px` });
  ghost.width = ui.canvas.width;
  ghost.height = ui.canvas.height;
  ghost.getContext('2d').drawImage(ui.canvas, 0, 0);
  ui.tilt.append(ghost);
  ui.stageGrid.classList.add('is-wide');
  clearTimeout(flyThrough.timer);
  flyThrough.timer = setTimeout(() => ui.stageGrid.classList.remove('is-wide'), 900);
  gsap.to(ghost, { z: 360, scale: 1.1, autoAlpha: 0, duration: 0.7, ease: 'power2.in', onComplete: () => ghost.remove() });
  gsap.fromTo(ui.device, { z: -520, scale: 0.5, autoAlpha: 0 }, { z: 0, scale: 1, autoAlpha: 1, duration: 1.1, ease: 'expo.out', delay: 0.1, overwrite: true, clearProps: 'transform,opacity,visibility' });
}

function selectTemplate(id) {
  if (id === doc.template) return;
  flyThrough();
  undoStack.push(doc);
  doc.template = id;
  doc.overrides = {};
  doc.pages.forEach((page) => (page.marks = null));
  commit({ sync: true });
}

/** Mostra i template della famiglia scelta il cui nome contiene il testo cercato. */
function filterTemplates() {
  const query = normalize(ui.templateSearch?.value ?? '');
  let shown = 0;
  $$('[data-family-of]').forEach((item) => {
    const inFamily = family === 'all' || (family === 'free' ? item.dataset.free === 'true' : item.dataset.familyOf === family);
    const visible = inFamily && (!query || item.dataset.name.includes(query));
    item.hidden = !visible;
    if (visible) shown += 1;
  });
  ui.templateEmpty.hidden = shown > 0;
  $$('[data-family]').forEach((node) => node.setAttribute('aria-pressed', String(node.dataset.family === family)));
  queueThumbnails(0);
}

function setPhone(state) {
  if (state === phone) return;
  phone = state;
  ui.tilt.style.setProperty('--rx', '0deg');
  ui.tilt.style.setProperty('--ry', '0deg');
  syncAll();
  layoutStage();
  requestRender();
  if (hasGsap() && !reduceMotion) window.gsap.from(ui.device, { scale: 0.94, autoAlpha: 0.4, duration: 0.6, ease: 'expo.out' });
}

function inspire() {
  const pool = quotesFor(lang).filter((quote) => smarten(quote.t) !== smarten(currentPage().text));
  const quote = pool[Math.floor(Math.random() * pool.length)];
  undoStack.push(doc);
  Object.assign(currentPage(), { text: quote.t, author: quote.a, work: quote.w, marks: null });
  commit({ sync: true, thumbnails: true });
  flashPreview();
}

function setActive(index) {
  active = Math.max(0, Math.min(doc.pages.length - 1, index));
  syncAll();
  requestRender();
  scheduleThumbnails(150);
}

function undoRedo(kind) {
  const next = kind === 'undo' ? undoStack.undo(doc) : undoStack.redo(doc);
  if (!next) return;
  doc = sanitizeDoc(next);
  active = Math.min(active, doc.pages.length - 1);
  commit({ sync: true, thumbnails: true });
}

function bindEvents() {
  bindPointer();
  bindTilt();

  input('text').addEventListener('input', (event) => {
    beginEdit();
    const page = currentPage();
    const before = tokensOf(page.text);
    page.text = event.target.value.slice(0, 280);
    if (page.marks) page.marks = remapMarks(page.marks, before, tokensOf(page.text));
    updateCharCount();
    commit({ thumbnails: 450 });
    renderPagesList();
  });
  for (const name of ['author', 'work']) {
    input(name).addEventListener('input', (event) => {
      beginEdit();
      currentPage()[name] = event.target.value.slice(0, 80);
      commit({ thumbnails: 600 });
    });
  }
  input('handle').addEventListener('input', (event) => {
    beginEdit();
    doc.handle = event.target.value.slice(0, 40);
    commit({ thumbnails: 600 });
  });
  input('pageStart').addEventListener('input', (event) => {
    const value = Number.parseInt(event.target.value, 10);
    if (!Number.isFinite(value)) return;
    beginEdit();
    doc.pageStart = Math.min(999, Math.max(1, value));
    commit();
  });
  input('size').addEventListener('input', (event) => {
    beginEdit();
    const value = Number(event.target.value);
    if (value === 100) delete doc.overrides.size;
    else doc.overrides.size = value;
    commit();
  });
  input('showAuthor').addEventListener('change', (event) => {
    undoStack.push(doc);
    doc.showAuthor = event.target.checked;
    commit({ thumbnails: true });
  });
  for (const name of ['pageNumber', 'runningHead', 'arrow']) {
    input(name).addEventListener('change', (event) => setOverride(name, event.target.checked));
  }
  ui.templateSearch?.addEventListener('input', filterTemplates);

  document.addEventListener('click', (event) => {
    const target = event.target.closest('button');
    if (!target) return;
    const data = target.dataset;
    if (data.format) {
      if (data.format === doc.format) return;
      undoStack.push(doc);
      doc.format = data.format;
      syncAll();
      layoutStage();
      commit({ thumbnails: true });
      flashPreview();
    } else if (data.tool) {
      tool = data.tool;
      syncAll();
    } else if (data.swatch) {
      setOverride(tool === 'h' ? 'hl' : 'pen', data.swatch);
    } else if (data.templateCard) {
      selectTemplate(data.templateCard);
    } else if (data.family) {
      family = data.family;
      filterTemplates();
    } else if (data.view) {
      setPhone(data.view === 'phone' ? !phone : false);
    } else if (data.paper) {
      setOverride('paper', data.paper);
    } else if (data.font) {
      setOverride('font', data.font);
    } else if (data.ink) {
      setOverride('ink', data.ink);
    } else if (data.pen) {
      setOverride('pen', data.pen);
    } else if (data.align) {
      setOverride('align', data.align);
    } else if (data.quoteMode) {
      undoStack.push(doc);
      doc.quoteMarks = data.quoteMode;
      commit({ sync: true, thumbnails: true });
    } else if (data.scale) {
      exportScale = Number(data.scale);
      syncAll();
    } else if (data.pageIndex) {
      setActive(Number(data.pageIndex));
    } else if (data.removePage) {
      undoStack.push(doc);
      doc.pages.splice(Number(data.removePage), 1);
      setActive(Math.min(active, doc.pages.length - 1));
      commit({ sync: true });
    } else if (data.sheetTab) {
      selectSheet(data.sheetTab);
    } else if (data.tab) {
      selectTab(data.tab);
    } else if (data.action) {
      runAction(data.action, target);
    }
  });

  action('share').forEach((button) => {
    if (typeof navigator.canShare === 'function') button.hidden = false;
    button.addEventListener('pointerdown', () => {
      if (!prepared && (hasPro() || isFree(getTemplate(doc.template)))) prepareShare();
    });
  });

  document.addEventListener('keydown', (event) => {
    const typing = event.target.closest('input, textarea');
    const mod = event.ctrlKey || event.metaKey;
    if (mod && !typing && event.key.toLowerCase() === 'z') {
      event.preventDefault();
      undoRedo(event.shiftKey ? 'redo' : 'undo');
    } else if (mod && !typing && event.key.toLowerCase() === 'y') {
      event.preventDefault();
      undoRedo('redo');
    }
  });

  // Frecce sinistra e destra tra le schede, sia quelle del computer sia quelle in basso sul telefono.
  const arrows = (tabs, choose) =>
    tabs.forEach((tab, index) => {
      tab.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
        event.preventDefault();
        const next = tabs[(index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        choose(next);
        next.focus();
      });
    });
  arrows($$('[data-tab]'), (tab) => selectTab(tab.dataset.tab));
  arrows($$('[data-sheet-tab]'), (tab) => openSheet(tab.dataset.sheetTab));
}

function selectTab(name) {
  $$('[data-tab]').forEach((tab) => {
    const on = tab.dataset.tab === name;
    tab.setAttribute('aria-selected', String(on));
    tab.tabIndex = on ? 0 : -1;
  });
  $$('[data-tabpanel]').forEach((panel) => {
    const on = panel.dataset.tabpanel === name;
    panel.hidden = !on;
    if (on && hasGsap() && !reduceMotion) window.gsap.from(panel.children, { y: 14, autoAlpha: 0, duration: 0.5, stagger: 0.03, ease: 'expo.out' });
  });
  if (name === 'templates') queueThumbnails(0);
}

/* ---------- Telefono: schede in basso e tastiera ---------- */

const narrowScreen = window.matchMedia('(max-width: 1023.98px)');
const touchScreen = window.matchMedia('(hover: none) and (pointer: coarse)');
// Telefono in orizzontale: anteprima e pannello affiancati, il pannello non si chiude (vedi app.css).
const sideBySide = window.matchMedia('(min-width: 600px) and (max-width: 1023.98px) and (max-height: 500px)');
const TEXT_FIELDS = 'textarea, input[type="text"], input[type="number"], input[type="email"]';
let baseHeight = 0;
let baseWidth = 0;
let keyboardSeen = false;
let composeTimer = 0;
let revealTimer = 0;

/** Tocco su una scheda: apre il suo pannello, o lo chiude se era già aperto. */
function selectSheet(name) {
  if (name === sheet) sheetOpen = sideBySide.matches || !sheetOpen;
  else {
    sheet = name;
    sheetOpen = true;
  }
  applySheet();
}

function openSheet(name) {
  sheet = name;
  sheetOpen = true;
  applySheet();
}

function applySheet() {
  editor.dataset.sheet = sheet;
  editor.dataset.sheetOpen = String(sheetOpen);
  $$('[data-sheet-tab]').forEach((tab) => {
    const on = tab.dataset.sheetTab === sheet;
    tab.setAttribute('aria-selected', String(on));
    tab.setAttribute('aria-expanded', String(on && sheetOpen));
    tab.tabIndex = on ? 0 : -1;
  });
  if (sheetOpen && sheet !== 'text') selectTab(sheet);
}

/**
 * La pagina segue la parte di schermo davvero visibile (visualViewport): con la tastiera aperta
 * l'editor si restringe sopra di essa invece di finirci sotto.
 */
function updateViewport() {
  const viewport = window.visualViewport;
  // Durante lo zoom con due dita la pagina resta com'è.
  if (viewport && Math.abs(viewport.scale - 1) > 0.01) return;
  const height = viewport ? viewport.height : window.innerHeight;
  const width = viewport ? viewport.width : window.innerWidth;
  const root = document.documentElement.style;
  root.setProperty('--vv-h', `${height}px`);
  root.setProperty('--vv-top', `${viewport ? viewport.offsetTop : 0}px`);
  if (!composing) return;
  if (Math.abs(width - baseWidth) > 1) {
    // Il telefono è stato ruotato: le misure di partenza non valgono più.
    document.activeElement?.blur?.();
    return;
  }
  if (height < baseHeight * 0.82) keyboardSeen = true;
  else if (keyboardSeen && height > baseHeight * 0.9) {
    // Su Android il tasto indietro chiude la tastiera ma lascia il campo attivo.
    document.activeElement?.blur?.();
    return;
  }
  clearTimeout(revealTimer);
  revealTimer = setTimeout(() => {
    const field = document.activeElement;
    if (composing && field?.matches?.(TEXT_FIELDS)) revealField(field);
  }, 60);
}

/** Tiene visibile, dentro il pannello, il campo in cui si sta scrivendo (con la sua etichetta). */
function revealField(field) {
  const panel = field.closest('[data-panel-text], [data-panel-right], [data-panel-login]');
  if (!panel) return;
  const box = panel.getBoundingClientRect();
  const rect = field.getBoundingClientRect();
  const top = rect.top - box.top - 36;
  const bottom = rect.bottom - box.bottom + 12;
  if (top < 0) panel.scrollTop += top;
  else if (bottom > 0) panel.scrollTop += Math.min(bottom, top);
}

function enterCompose(field) {
  clearTimeout(composeTimer);
  if (!narrowScreen.matches || !touchScreen.matches) return;
  if (!composing) {
    const viewport = window.visualViewport;
    composing = true;
    keyboardSeen = false;
    baseHeight = viewport ? viewport.height : window.innerHeight;
    baseWidth = viewport ? viewport.width : window.innerWidth;
    document.documentElement.classList.add('composing');
  }
  requestAnimationFrame(() => revealField(field));
}

function exitCompose() {
  clearTimeout(composeTimer);
  if (!composing) return;
  composing = false;
  keyboardSeen = false;
  document.documentElement.classList.remove('composing');
  if (thumbsWaiting) queueThumbnails(200);
}

function initMobileShell() {
  let frame = 0;
  const onViewport = () => {
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      updateViewport();
    });
  };
  window.visualViewport?.addEventListener('resize', onViewport);
  window.visualViewport?.addEventListener('scroll', onViewport);
  window.addEventListener('resize', onViewport);
  updateViewport();

  editor.addEventListener('focusin', (event) => {
    if (event.target.matches(TEXT_FIELDS)) enterCompose(event.target);
  });
  editor.addEventListener('focusout', () => {
    clearTimeout(composeTimer);
    // Si aspetta un attimo: passando da un campo all'altro la tastiera resta aperta.
    composeTimer = setTimeout(() => {
      if (!document.activeElement?.matches?.(TEXT_FIELDS)) exitCompose();
    }, 120);
  });
  // Mentre si scrive, toccare un pulsante del pannello non deve chiudere la tastiera.
  editor.addEventListener('mousedown', (event) => {
    if (composing && event.target.closest('button')) event.preventDefault();
  });
  narrowScreen.addEventListener?.('change', () => {
    if (!narrowScreen.matches) exitCompose();
  });
  sideBySide.addEventListener?.('change', () => {
    if (sideBySide.matches && !sheetOpen) openSheet(sheet);
  });

  applySheet();
}

function runAction(name) {
  switch (name) {
    case 'download':
      download();
      break;
    case 'share':
      share();
      break;
    case 'copy-link':
      copyLink();
      break;
    case 'account':
      openDialog('account');
      break;
    case 'pro':
      openPro();
      break;
    case 'inspire':
      inspire();
      break;
    case 'undo':
    case 'redo':
      undoRedo(name);
      break;
    case 'auto-marks':
      undoStack.push(doc);
      currentPage().marks = null;
      commit();
      break;
    case 'clear-marks':
      undoStack.push(doc);
      currentPage().marks = {};
      commit();
      break;
    case 'reroll':
      undoStack.push(doc);
      doc.seed = randomSeed();
      commit({ thumbnails: true });
      flashPreview();
      break;
    case 'reset-template':
      undoStack.push(doc);
      doc.overrides = {};
      doc.pages.forEach((page) => (page.marks = null));
      commit({ sync: true });
      flashPreview();
      break;
    case 'add-page': {
      if (doc.pages.length >= MAX_PAGES) {
        toast(t('toast.maxPages'));
        break;
      }
      undoStack.push(doc);
      const page = currentPage();
      doc.pages.push({ text: '', author: page.author, work: page.work, marks: null });
      setActive(doc.pages.length - 1);
      commit({ sync: true });
      openSheet('text');
      input('text').focus();
      break;
    }
    case 'done-typing':
      document.activeElement?.blur?.();
      break;
    case 'safe':
      showSafe = !showSafe;
      syncAll();
      drawOverlay();
      break;
    default:
      break;
  }
}

start();
