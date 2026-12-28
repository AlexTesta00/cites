// Homepage: mazzo di template in 3D nell'intestazione, contatore, giostra dei template,
// miniature dei passi e comparse allo scorrimento.

import { $, $$, finePointer, hasGsap, initCommon, initReveals, reduceMotion } from './app.js';
import { formatNumber, lang, t } from './i18n.js';
import { readCounter, recordVisit } from './counter.js';
import { getFormat } from './engine/formats.js';
import { prepareFonts, renderPage } from './engine/render.js';
import { QUOTES, SINGLE_WORD } from './engine/samples.js';
import { FAMILIES, TEMPLATES, getTemplate, isFree, templateName } from './engine/templates.js';

initCommon();
recordVisit('home');
const gsap = window.gsap;
const createPath = lang === 'en' ? '/en/create' : '/crea';
const EASE = 'cubic-bezier(0.2, 0.75, 0.15, 1)';
const pad = (n) => String(n).padStart(2, '0');
const idle = () => new Promise((resolve) => (window.requestIdleCallback ? window.requestIdleCallback(() => resolve(), { timeout: 160 }) : setTimeout(resolve, 16)));

function sampleDoc(template, index, seed = 7) {
  const list = QUOTES[lang] ?? QUOTES.it;
  const quote = template.sample < 0 ? SINGLE_WORD[lang] : list[(template.sample + index) % list.length];
  return {
    template: template.id,
    format: 'post',
    seed: seed + index * 31,
    quoteMarks: 'none',
    showAuthor: true,
    handle: '',
    pageStart: 124 + index,
    overrides: {},
    pages: [{ text: quote.t, author: quote.a, work: quote.w, marks: null }],
  };
}

/** Disegna un template su una tela larga cssWidth pixel; con clean = false c'è la firma del gratuito. */
async function drawInto(canvas, doc, cssWidth, clean = true) {
  await prepareFonts(doc).catch(() => []);
  const dpr = Math.min(2, window.devicePixelRatio || 1);
  const { w, h } = getFormat(doc.format);
  const scale = (cssWidth * dpr) / w;
  canvas.width = Math.round(w * scale);
  canvas.height = Math.round(h * scale);
  renderPage(canvas.getContext('2d'), doc, 0, { scale, lang, total: 1, clean });
}

const familyLabel = (template) => {
  const family = FAMILIES.find((item) => item.id === template.family);
  if (!family) return '';
  return family.isNew ? t('family.newLabel', { name: family.name[lang] }) : family.name[lang];
};

/* ---------- Mazzo dell'intestazione ---------- */

const DECK = ['porcellana', 'sipario', 'classico'];
// Le carte dietro restano opache e in ombra (light), così i testi non si leggono uno sull'altro.
const SLOTS = [
  { x: 0, y: 0, z: 0, light: 1 },
  { x: 96, y: -48, z: -220, light: 0.55 },
  { x: 192, y: -96, z: -440, light: 0.28 },
];

function heroDeck() {
  const deck = $('[data-deck]');
  if (!deck) return;
  const tilt = $('[data-deck-tilt]', deck);
  const cards = $$('[data-deck-card]', deck);
  const nameNode = $('[data-deck-name]', deck);
  const indexNode = $('[data-deck-index]', deck);
  let front = 0;
  let leaving = -1;
  let returning = -1;
  let width = 360;
  let painted = 0;
  let lastManual = 0;

  const measure = () => {
    width = Math.round(Math.min(360, deck.clientHeight * 0.56, deck.clientWidth * 0.62)) || 300;
  };

  const layout = () => {
    const k = width / 360;
    const height = Math.round(width * 1.25);
    cards.forEach((card, i) => {
      const slot = SLOTS[(i - front + 3) % 3];
      let transform = `translate3d(${slot.x * k}px, ${slot.y * k}px, ${slot.z * k}px) rotateY(-16deg) rotateX(5deg)`;
      let opacity = 1;
      let transition = `transform 1s ${EASE}, opacity 0.8s ease`;
      if (i === leaving) {
        // Attraverso la griglia: la carta davanti viene incontro e svanisce.
        transform = `translate3d(${-80 * k}px, ${46 * k}px, ${320 * k}px) rotateY(-8deg) rotateX(2deg)`;
        opacity = 0;
        transition = `transform 0.7s ${EASE}, opacity 0.5s ease`;
      } else if (i === returning) {
        transition = 'opacity 1s ease';
      }
      Object.assign(card.style, { width: `${width}px`, height: `${height}px`, left: `${-width / 2}px`, top: `${-height / 2}px`, transform, opacity: String(opacity), transition });
      card.style.setProperty('--light', String(i === leaving ? 1 : slot.light));
    });
    if (nameNode) nameNode.textContent = templateName(getTemplate(DECK[front]), lang);
    if (indexNode) indexNode.textContent = pad(front + 1);
  };

  const paint = async () => {
    painted = width;
    for (let i = 0; i < cards.length; i += 1) {
      const canvas = cards[i].querySelector('canvas') ?? cards[i].appendChild(document.createElement('canvas'));
      canvas.setAttribute('aria-hidden', 'true');
      await drawInto(canvas, sampleDoc(getTemplate(DECK[i]), i, 11), width);
    }
  };

  const move = (dir) => {
    if (leaving !== -1) return;
    const previous = front;
    front = (front + dir + 3) % 3;
    if (reduceMotion) {
      layout();
      return;
    }
    leaving = previous;
    returning = -1;
    layout();
    setTimeout(() => {
      leaving = -1;
      returning = previous;
      layout();
    }, 640);
    setTimeout(() => {
      returning = -1;
      layout();
    }, 1700);
  };

  measure();
  layout();
  paint();

  $('[data-deck-prev]', deck)?.addEventListener('click', () => {
    lastManual = Date.now();
    move(-1);
  });
  $('[data-deck-next]', deck)?.addEventListener('click', () => {
    lastManual = Date.now();
    move(1);
  });

  // Inclinazione seguendo il mouse.
  let hovering = false;
  deck.addEventListener('pointerenter', () => (hovering = true));
  deck.addEventListener('pointerleave', () => {
    hovering = false;
    tilt.style.setProperty('--rx', '0deg');
    tilt.style.setProperty('--ry', '0deg');
  });
  if (finePointer && !reduceMotion) {
    deck.addEventListener('pointermove', (event) => {
      const rect = deck.getBoundingClientRect();
      const ry = Math.round(((event.clientX - rect.left) / rect.width - 0.5) * 16) / 2;
      const rx = Math.round(-((event.clientY - rect.top) / rect.height - 0.5) * 12) / 2;
      tilt.style.setProperty('--rx', `${rx}deg`);
      tilt.style.setProperty('--ry', `${ry}deg`);
    });
  }

  // Il mazzo gira da solo, ma non mentre lo si guarda da vicino o lo si usa.
  let visible = true;
  new IntersectionObserver(([entry]) => (visible = entry.isIntersecting)).observe(deck);
  if (!reduceMotion) {
    setInterval(() => {
      if (!hovering && visible && !document.hidden && !deck.contains(document.activeElement) && Date.now() - lastManual > 6000) move(1);
    }, 5200);
  }

  let resizeTimer = 0;
  new ResizeObserver(() => {
    const before = width;
    measure();
    if (Math.abs(width - before) < 1) return;
    layout();
    clearTimeout(resizeTimer);
    if (width > painted * 1.15) resizeTimer = setTimeout(paint, 200);
  }).observe(deck);
}

/* ---------- Numeri ---------- */

async function stats() {
  const totals = await readCounter();
  const people = $('[data-count="people"]');
  const images = $('[data-count="images"]');
  const label = $('[data-people-label]');
  if (!people || !images) return;
  const values = { people: totals?.people ?? 0, images: totals?.images ?? 0 };
  if (label) {
    if (values.people === 0) label.textContent = label.dataset.zero;
    else label.textContent = values.people === 1 ? label.dataset.one : label.dataset.many;
  }
  const show = (node, value) => (node.textContent = formatNumber(Math.round(value)));
  if (!hasGsap() || reduceMotion || !window.ScrollTrigger) {
    show(people, values.people);
    show(images, values.images);
    return;
  }
  const counter = { people: 0, images: 0 };
  gsap.to(counter, {
    people: values.people,
    images: values.images,
    duration: 2.2,
    ease: 'expo.out',
    scrollTrigger: { trigger: '[data-stats]', start: 'top 80%', once: true },
    onUpdate: () => {
      show(people, counter.people);
      show(images, counter.images);
    },
  });
  gsap.from('[data-stats] > div > *', { y: 24, autoAlpha: 0, duration: 1, stagger: 0.04, ease: 'expo.out', scrollTrigger: { trigger: '[data-stats]', start: 'top 85%', once: true } });
}

/* ---------- Giostra dei template ---------- */

const X = [0, 300, 540, 740];
const Z = [60, -80, -240, -420];
const ROTATE = [0, 34, 44, 50];
const LIGHT = [1, 0.84, 0.5, 0.26];

function templateCarousel() {
  const wrap = $('[data-carousel]');
  const track = $('[data-carousel-track]');
  const filters = $('[data-tpl-filters]');
  if (!wrap || !track || !filters) return;
  const nameNode = $('[data-carousel-name]');
  const familyNode = $('[data-carousel-family]');
  const indexNode = $('[data-carousel-index]');
  const totalNode = $('[data-carousel-total]');
  const cta = $('[data-carousel-cta]');

  let family = 'all';
  let list = TEMPLATES;
  let selected = 0;
  let cardWidth = 300;
  let wrapWidth = 0;
  let started = false;
  const cards = new Map();
  const canvases = new Map();

  const chip = (id, label, isNew) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'chip shrink-0';
    button.dataset.filter = id;
    button.setAttribute('aria-pressed', String(id === family));
    button.append(label);
    if (isNew) {
      const tag = document.createElement('span');
      tag.className = 'new-tag';
      tag.textContent = t('family.new');
      button.append(tag);
    }
    return button;
  };
  filters.replaceChildren(
    chip('all', t('family.all'), false),
    chip('free', t('family.free'), false),
    ...FAMILIES.map((item) => chip(item.id, item.name[lang], item.isNew)),
  );

  // Con molti template la giostra è un anello; con pochi è una fila.
  const circular = () => list.length >= 8;
  const offsetOf = (index) => {
    if (!circular()) return index - selected;
    const n = list.length;
    let offset = (((index - selected) % n) + n) % n;
    if (offset > n / 2) offset -= n;
    return offset;
  };
  const distance = (id) => {
    const index = list.findIndex((item) => item.id === id);
    return index < 0 ? Infinity : Math.abs(offsetOf(index));
  };

  // Le tele si disegnano una alla volta, prima le più vicine alla carta scelta.
  const queue = [];
  let drawing = false;
  const pump = async () => {
    if (drawing) return;
    drawing = true;
    while (queue.length) {
      queue.sort((a, b) => distance(a.template.id) - distance(b.template.id));
      const job = queue.shift();
      await drawInto(job.canvas, sampleDoc(job.template, 0, 3), 300);
      job.canvas.style.opacity = '1';
      await idle();
    }
    drawing = false;
  };
  const canvasFor = (template) => {
    let canvas = canvases.get(template.id);
    if (!canvas) {
      canvas = document.createElement('canvas');
      canvas.setAttribute('aria-hidden', 'true');
      canvas.style.opacity = '0';
      canvas.style.transition = 'opacity 0.5s ease';
      canvases.set(template.id, canvas);
      queue.push({ template, canvas });
      pump();
    }
    return canvas;
  };

  const measure = () => {
    wrapWidth = wrap.clientWidth || 1000;
    cardWidth = Math.round(Math.min(300, Math.max(180, wrapWidth * 0.52)));
    wrap.style.height = `${Math.round(cardWidth * 1.25 + 95 * (cardWidth / 300))}px`;
  };

  const place = (card, offset, animate) => {
    const a = Math.min(Math.abs(offset), 3);
    const sign = Math.sign(offset);
    const k = cardWidth / 300;
    const hidden = Math.abs(offset) > 3;
    card.style.transition = animate ? '' : 'none';
    Object.assign(card.style, {
      width: `${cardWidth}px`,
      height: `${Math.round(cardWidth * 1.25)}px`,
      left: `${-cardWidth / 2}px`,
      transform: `translate3d(${X[a] * sign * k}px, 0px, ${Z[a] * k}px) rotateY(${ROTATE[a] * -sign}deg)`,
      opacity: hidden ? '0' : '1',
      pointerEvents: hidden ? 'none' : '',
    });
    card.style.setProperty('--light', String(LIGHT[a]));
    card.tabIndex = offset === 0 ? 0 : -1;
    card.dataset.offset = String(offset);
    if (!animate) {
      void card.offsetWidth;
      card.style.transition = '';
    }
  };

  const render = () => {
    const keep = new Set();
    list.forEach((template, index) => {
      const offset = offsetOf(index);
      if (Math.abs(offset) > 4) return;
      keep.add(template.id);
      let card = cards.get(template.id);
      if (!card) {
        card = document.createElement('button');
        card.type = 'button';
        card.className = 'carousel-card';
        card.dataset.id = template.id;
        card.append(canvasFor(template));
        cards.set(template.id, card);
        track.append(card);
        place(card, offset, false);
      } else {
        place(card, offset, Math.abs(Number(card.dataset.offset) - offset) <= 3);
      }
      const name = templateName(template, lang);
      card.setAttribute('aria-label', t(offset !== 0 ? 'template.show' : isFree(template) ? 'template.use' : 'template.try', { name }));
    });
    for (const [id, card] of cards) {
      if (keep.has(id)) continue;
      card.remove();
      cards.delete(id);
    }
    const current = list[selected];
    nameNode.textContent = templateName(current, lang);
    familyNode.textContent = `${familyLabel(current)} · ${isFree(current) ? t('family.free') : 'Pro'}`;
    indexNode.textContent = pad(selected + 1);
    totalNode.textContent = pad(list.length);
    cta.href = `${createPath}?t=${encodeURIComponent(current.id)}`;
  };

  const go = (step) => {
    const n = list.length;
    selected = circular() ? (selected + step + n) % n : Math.max(0, Math.min(n - 1, selected + step));
    render();
  };

  const start = () => {
    if (started) return;
    started = true;
    measure();
    render();
    // L'altezza della giostra dipende dalla larghezza: le comparse più in basso vanno ricalcolate.
    window.ScrollTrigger?.refresh();
  };

  filters.addEventListener('click', (event) => {
    const button = event.target.closest('[data-filter]');
    if (!button || button.dataset.filter === family) return;
    family = button.dataset.filter;
    $$('[data-filter]', filters).forEach((node) => node.setAttribute('aria-pressed', String(node === button)));
    const currentId = list[selected]?.id;
    const next = family === 'all' ? TEMPLATES : TEMPLATES.filter((item) => (family === 'free' ? isFree(item) : item.family === family));
    const swap = () => {
      list = next;
      const kept = list.findIndex((item) => item.id === currentId);
      if (family === 'all' && kept >= 0) selected = kept;
      else selected = circular() ? 0 : Math.floor((list.length - 1) / 2);
      for (const card of cards.values()) card.remove();
      cards.clear();
      if (started) render();
      track.style.opacity = '1';
    };
    if (reduceMotion || !started) swap();
    else {
      track.style.opacity = '0';
      setTimeout(swap, 260);
    }
  });

  $('[data-carousel-prev]')?.addEventListener('click', () => go(-1));
  $('[data-carousel-next]')?.addEventListener('click', () => go(1));

  // Clic su una carta di lato: diventa quella davanti. Clic su quella davanti: si apre nell'editor.
  let swiped = false;
  track.addEventListener('click', (event) => {
    const card = event.target.closest('.carousel-card');
    if (!card || swiped) return;
    const index = list.findIndex((item) => item.id === card.dataset.id);
    if (index < 0) return;
    if (index === selected) cta.click();
    else {
      selected = index;
      render();
    }
  });
  wrap.addEventListener('keydown', (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    go(event.key === 'ArrowRight' ? 1 : -1);
    cards.get(list[selected].id)?.focus({ preventScroll: true });
  });

  // Scorrimento con il dito (o trascinando con il mouse).
  let startX = null;
  wrap.addEventListener('pointerdown', (event) => {
    startX = event.clientX;
    swiped = false;
  });
  wrap.addEventListener('pointerup', (event) => {
    if (startX === null) return;
    const dx = event.clientX - startX;
    startX = null;
    if (Math.abs(dx) < 40) return;
    swiped = true;
    go(dx < 0 ? 1 : -1);
    setTimeout(() => (swiped = false), 60);
  });
  wrap.addEventListener('pointercancel', () => (startX = null));

  // Le tele si preparano solo quando la giostra si avvicina.
  const observer = new IntersectionObserver(
    (entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) return;
      observer.disconnect();
      start();
    },
    { rootMargin: '600px 0px' },
  );
  observer.observe(wrap);
  render();

  new ResizeObserver(() => {
    if (!started || Math.abs(wrap.clientWidth - wrapWidth) < 1) return;
    measure();
    cards.forEach((card) => place(card, Number(card.dataset.offset), false));
    window.ScrollTrigger?.refresh();
  }).observe(wrap);
}

/* ---------- Miniature del secondo passo ---------- */

function miniCards() {
  const host = $('[data-mini-cards]');
  if (!host) return;
  const observer = new IntersectionObserver(
    async (entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) return;
      observer.disconnect();
      const cards = $$('[data-mini-card]', host);
      for (let i = 0; i < cards.length; i += 1) {
        const canvas = document.createElement('canvas');
        canvas.setAttribute('aria-hidden', 'true');
        cards[i].append(canvas);
        await drawInto(canvas, sampleDoc(getTemplate(cards[i].dataset.miniCard), i, 5), 96);
      }
    },
    { rootMargin: '400px 0px' },
  );
  observer.observe(host);
}

/* ---------- Gratis e Pro: la stessa immagine, con e senza firma ---------- */

function plans() {
  const images = $$('[data-plan-image]');
  if (!images.length) return;
  const observer = new IntersectionObserver(
    async (entries) => {
      if (!entries.some((entry) => entry.isIntersecting)) return;
      observer.disconnect();
      const doc = { ...sampleDoc(getTemplate('penombra'), 0, 5), format: 'wide' };
      for (const node of images) {
        const canvas = node.appendChild(document.createElement('canvas'));
        await drawInto(canvas, doc, node.clientWidth, node.dataset.planImage === 'pro');
      }
    },
    { rootMargin: '500px 0px' },
  );
  observer.observe(images[0]);
}

/* ---------- Comparse ---------- */

function sections() {
  if (!hasGsap() || reduceMotion || !window.ScrollTrigger) return;
  $$('[data-step]').forEach((step) => {
    gsap.from(step.children, { y: 30, autoAlpha: 0, duration: 1, stagger: 0.08, ease: 'expo.out', scrollTrigger: { trigger: step, start: 'top 85%', once: true } });
  });
  gsap.set('[data-feature]', { y: 30, autoAlpha: 0 });
  window.ScrollTrigger.batch('[data-feature]', {
    start: 'top 92%',
    once: true,
    onEnter: (batch) => gsap.to(batch, { y: 0, autoAlpha: 1, duration: 0.9, stagger: 0.07, ease: 'expo.out', overwrite: true }),
  });
  gsap.from('[data-plan]', { y: 40, autoAlpha: 0, duration: 1.1, stagger: 0.12, ease: 'expo.out', scrollTrigger: { trigger: '[data-plans]', start: 'top 88%', once: true } });
  gsap.from('[data-tpl-filters] > *', { y: 16, autoAlpha: 0, duration: 0.7, stagger: 0.035, ease: 'expo.out', scrollTrigger: { trigger: '[data-tpl-filters]', start: 'top 92%', once: true } });
  gsap.from('[data-carousel]', { y: 60, autoAlpha: 0, duration: 1.2, ease: 'expo.out', scrollTrigger: { trigger: '[data-carousel]', start: 'top 90%', once: true } });
}

initReveals($('main'));
heroDeck();
stats();
templateCarousel();
miniCards();
plans();
sections();
