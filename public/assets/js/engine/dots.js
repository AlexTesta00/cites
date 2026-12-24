// Template "Carta e puntini", nello stile di alextesta.space: marmo chiaro (o nero, il sipario), griglia
// sottile con i crocini, sfere di porcellana e di lacca con il punto blu in orbita, arco con le tacche,
// quadrante, schede bianche. Geist per il testo, Geist Mono per le etichette, Doto (a puntini) per i numeri
// e la parola evidenziata. Misure in unità di uscita; em = 1/24 del lato di riferimento, come in night.js.

import { FONTS, fontString } from './fonts.js';
import { rgba } from './palette.js';
import { currentScale, paintVeins } from './paper.js';
import { fillSpaced, roundedPath } from './decor.js';
import { hashString, seeded } from './random.js';
import { punctuationSpan } from './text.js';
import { emOf, hairline, setSpacing, spacedWidth } from './night.js';

const DEG = Math.PI / 180;
export const ACCENT = '#0A47FF';
export const ACCENT_DARK = '#2E62FF';
const CARTA = '#F2F2F0';
const INK = '#0B0B0B';

/** Corpo delle etichette in Geist Mono, in em. */
const MONO = 0.68;
/** Altezza della riga in basso (contatore, firma, pillola), in em. */
const ROW = 1.5;

const two = (n) => String(n).padStart(2, '0');

function tone(dark) {
  return dark
    ? { fg: CARTA, muted: '#9C9C98', faint: '#6B6B68', rule: '#2A2A2A', card: '#131313', accent: ACCENT_DARK, line: (a) => rgba(CARTA, a) }
    : { fg: INK, muted: '#5B5B58', faint: '#B9B9B4', rule: '#D6D6D1', card: '#FFFFFF', accent: ACCENT, line: (a) => rgba(INK, a) };
}

/* ---------- Geometria di ogni scena ---------- */

/**
 * Posizioni della scena: margini, riquadro del testo, sfere, schede. Dipende solo da template, formato e
 * dalla presenza della riga in basso, così lo sfondo può restare in cache.
 * @param {boolean} row c'è qualcosa nella riga in basso (contatore, firma, freccia)
 */
export function dotsLayout(t, fmt, row) {
  const W = fmt.w;
  const H = fmt.h;
  const em = emOf(W, H);
  const ref = em * 24;
  const wide = W > H * 1.3;
  const side = Math.max(1.5 * em, W * 0.039);
  const top = fmt.safe ? fmt.safe.top + 0.4 * em : 1.6 * em;
  const bottom = H - (fmt.safe ? fmt.safe.bottom + 0.4 * em : 1.6 * em);
  const floor = row ? bottom - (ROW + 1.1) * em : bottom;
  // Nelle storie le sfere in alto scendono un po': la parte più alta resta sotto l'interfaccia di Instagram.
  const oy = fmt.safe ? fmt.safe.top * 0.5 : 0;
  // In orizzontale c'è più spazio ai lati: il corpo massimo cresce.
  const g = { W, H, em, ref, wide, side, left: side, right: W - side, top, bottom, floor, oy, grow: wide ? 1.35 : 1, valign: t.valign, crosses: [top - 0.8 * em, bottom + 0.8 * em] };
  const full = { x: side, y: top, w: W - side * 2, h: floor - top };
  const below = (y) => ({ ...full, y, h: floor - y });
  g.box = full;

  switch (t.scene) {
    case 'porcellana':
      g.white = wide ? { x: W * 0.81, y: H * 0.4, d: 0.62 * H } : { x: W - 0.17 * ref, y: oy + 0.25 * ref, d: 0.54 * ref };
      g.black = wide ? { x: W * 0.65, y: H * 0.65, d: 0.19 * H } : { x: W - 0.47 * ref, y: oy + 0.43 * ref, d: 0.17 * ref };
      g.box = wide ? { ...full, w: W * 0.54 } : below(Math.max(H * 0.4, oy + 0.48 * ref));
      break;
    case 'parola':
      g.black = { x: W - side - 0.06 * ref, y: top + 0.1 * ref, d: 0.12 * ref };
      g.box = wide ? { ...full, w: W * 0.72 } : below(top + 0.2 * ref);
      break;
    case 'puntini':
      g.box = wide ? { ...full, w: W * 0.8 } : full;
      break;
    case 'passo':
      if (wide) {
        g.arc = { x: W * 0.094 - 0.62 * H, y: H * 0.47, r: 0.62 * H, from: 0 };
        g.number = { x: W * 0.125, y: H * 0.47, size: 0.27 * H, align: 'left' };
        g.white = { x: W * 0.935, y: H * 0.89, d: 0.3 * H };
        g.black = { x: W * 0.93, y: H * 0.17, d: 0.15 * H };
        g.box = { ...full, x: W * 0.355, w: W * 0.48 };
        g.valign = 'center';
      } else {
        const arcY = Math.max(oy + 0.15 * ref, fmt.safe ? top : 0);
        g.arc = { x: W / 2, y: arcY - 1.2 * W, r: 1.2 * W, from: 90 };
        g.number = { x: W / 2, y: arcY + 0.17 * ref, size: 0.27 * ref, align: 'center' };
        g.white = { x: W * 0.93, y: arcY + 0.2 * ref, d: 0.23 * ref };
        g.black = { x: W * 0.17, y: arcY + 0.175 * ref, d: 0.105 * ref };
        g.box = below(arcY + 0.32 * ref);
        // In alto passa l'arco.
        g.crosses.shift();
      }
      break;
    case 'figura': {
      const inset = wide ? side + 0.9 * em : 2.5 * em;
      g.panel = { x: inset, y: top + 0.9 * em, w: W - inset * 2, h: floor - top - 3.9 * em };
      const p = g.panel;
      g.white = { x: p.x + p.w - 0.02 * ref, y: p.y + 0.06 * ref, d: 0.27 * ref };
      g.black = { x: p.x + p.w - 0.01 * ref, y: p.y + p.h - 0.105 * ref, d: 0.145 * ref };
      g.box = { x: p.x + 1.5 * em, y: p.y + 1.5 * em, w: p.w - 3 * em, h: p.h - 1.5 * em - 0.2 * ref };
      // La lastra ha già i suoi segni di taglio.
      g.crosses = [];
      break;
    }
    case 'messaggio': {
      const w = wide ? Math.min(W - side * 2, H * 1.15) : W - 3.8 * em;
      if (wide) g.grow = 1.1;
      g.card = { x: (W - w) / 2, w };
      g.white = { x: g.card.x + 0.03 * ref, y: floor - (row ? 0.17 : 0.1) * ref, d: 0.34 * ref };
      g.black = { x: g.card.x + w - 0.01 * ref, y: top + 0.08 * ref, d: 0.16 * ref };
      // Sopra al testo: testata, nuvoletta grigia; sotto: campo da riempire (vedi drawChat).
      g.box = { x: g.card.x + 1.85 * em, y: top + CHAT.above * em, w: w - 3.7 * em, h: floor - top - (CHAT.above + CHAT.below) * em };
      break;
    }
    case 'bozza': {
      const w = wide ? Math.min(W - side * 2, H * 1.35) : W - 3.8 * em;
      const y = top + 0.8 * em;
      g.card = { x: (W - w) / 2, y, w, h: floor - 0.8 * em - y, head: 2.6 * em, foot: 2.3 * em };
      const c = g.card;
      g.frame = { x: c.x + 1.2 * em, y: c.y + c.head + 1.2 * em, w: c.w - 2.4 * em, h: c.h - c.head - c.foot - 1.2 * em };
      g.white = { x: c.x + 0.05 * ref, y: c.y + c.h - (row ? 0.1 : 0.02) * ref, d: 0.3 * ref };
      g.black = { x: c.x + c.w - 0.02 * ref, y: c.y + 0.005 * ref, d: 0.13 * ref };
      g.box = { x: g.frame.x + 1.1 * em, y: g.frame.y + 0.9 * em, w: g.frame.w - 2.2 * em, h: g.frame.h - 1.8 * em };
      break;
    }
    case 'quadrante': {
      const r = Math.min((W - side * 2) / 2, (floor - top) / 2) * (wide ? 0.97 : 0.95);
      const cy = (top + floor) / 2;
      if (wide) g.grow = 1.15;
      g.dial = { x: W / 2, y: cy, r };
      g.white = { x: W / 2 + r * 0.84, y: cy - r * 0.78, d: r * 0.66 };
      g.black = { x: W / 2 - r * 0.76, y: cy + r * 0.74, d: r * 0.34 };
      g.box = { x: W / 2 - r * 0.64, y: cy - r * 0.56, w: r * 1.28, h: r * 1.12 };
      break;
    }
    case 'retino':
      g.halftone = wide ? { x: W * 0.8, y: H * 0.42, d: 0.74 * H } : { x: W - 0.27 * ref, y: oy + 0.26 * ref, d: 0.64 * ref };
      g.box = wide ? { ...full, w: W * 0.5 } : below(Math.max(H * 0.45, oy + 0.72 * ref));
      break;
    case 'sipario':
      g.white = wide ? { x: W * 0.9, y: H * 0.7, d: 0.24 * H } : { x: W / 2, y: floor - 0.15 * ref, d: 0.25 * ref };
      g.box = wide ? { ...full, x: W * 0.17, w: W * 0.66 } : { ...full, x: side + 0.5 * em, w: W - side * 2 - em, h: floor - 0.33 * ref - top };
      break;
    default:
      break;
  }
  return g;
}

/** Riquadro del testo della scena, meno lo spazio di etichette e didascalie. */
export function dotsBox(g, t, parts) {
  const box = { ...g.box };
  if (!parts) return box;
  if (t.author === 'tag') {
    const shift = (TAG.h + TAG.gap) * g.em;
    box.y += shift;
    box.h -= shift;
  }
  if (t.author === 'proof') box.h -= PROOF * g.em;
  if (t.author === 'foot') box.h -= footHeight(parts, g.em);
  return box;
}

/** Spazio sotto al testo per l'autore (stili attaccati al testo). */
export function dotsAuthorHeight(t, parts, em) {
  if (t.author === 'tag') return parts.author && parts.work ? 1.05 * em + 0.92 * em * 1.25 : 0;
  if (t.author === 'under') return 1.5 * em + monoRows(parts) * MONO * em * 1.75;
  return 0;
}

const TAG = { h: 1.32, w: 2.02, gap: 1.05 };
const PROOF = 3.4;
const CHAT = { head: 2.7, gap: 0.85, ask: 2.15, near: 0.55, padX: 0.95, padY: 0.78, field: 2.3, end: 0.85 };
CHAT.above = CHAT.head + CHAT.gap + CHAT.ask + CHAT.near + CHAT.padY;
CHAT.below = CHAT.padY + CHAT.gap + CHAT.field + CHAT.end;

const monoRows = (parts) => (parts.author ? 1 : 0) + (parts.work ? 1 : 0);
const footHeight = (parts, em) => 1.4 * em + monoRows(parts) * MONO * em * 1.75;

/* ---------- Scritte ---------- */

/** Linea di base per centrare le maiuscole sulla quota `cy`. */
function capBaseline(ctx, cy) {
  const m = ctx.measureText('H');
  return cy + (m.actualBoundingBoxAscent - m.actualBoundingBoxDescent) / 2;
}

/**
 * Fa stare una scritta in `maxWidth`: prima la rimpicciolisce, fino a `min` volte il corpo, poi la accorcia
 * con i puntini di sospensione, così resta leggibile. `widthAt(testo, corpo)` imposta il carattere e misura.
 */
export function fitLabel(text, size, maxWidth, min, widthAt) {
  let width = widthAt(text, size);
  if (width <= maxWidth) return { label: text, fs: size, width };
  const fs = size * Math.max(min, maxWidth / width);
  width = widthAt(text, fs);
  if (width <= maxWidth * 1.002) return { label: text, fs, width };
  const chars = [...text];
  const cut = (count) => `${chars.slice(0, count).join('').replace(/[\s.,;:–—-]+$/u, '')}…`;
  let low = 1;
  let high = chars.length;
  while (low < high) {
    const middle = Math.ceil((low + high) / 2);
    if (widthAt(cut(middle), fs) <= maxWidth) low = middle;
    else high = middle - 1;
  }
  const label = cut(low);
  return { label, fs, width: widthAt(label, fs) };
}

/**
 * Etichetta in Geist Mono maiuscolo, centrata in verticale su `cy`. Con `dot` ha il pallino blu davanti.
 * Se è più larga di `maxWidth` rimpicciolisce e poi si accorcia. Restituisce la larghezza.
 */
function mono(ctx, text, { x, cy, size, color, align = 'left', maxWidth = Infinity, min = 0.5, spacing = 0.08, dot = null, upper = true }) {
  if (!text) return 0;
  const lead = dot ? 1.35 : 0;
  setSpacing(ctx, 0);
  const { label, fs, width } = fitLabel(upper ? text.toUpperCase() : text, size, maxWidth, min, (value, corpo) => {
    ctx.font = fontString(FONTS.mono, corpo, { weight: 500 });
    return spacedWidth(ctx, value, corpo * spacing) + lead * corpo;
  });
  const start = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;
  if (dot) {
    ctx.fillStyle = dot;
    ctx.beginPath();
    ctx.arc(start + fs * 0.31, cy, fs * 0.31, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.fillStyle = color;
  fillSpaced(ctx, label, start + lead * fs, capBaseline(ctx, cy), fs * spacing, 'left');
  return width;
}

/** Riga in Geist (nomi, opere): se non ci sta rimpicciolisce e poi si accorcia. Restituisce la larghezza. */
function plain(ctx, text, { x, baseline, size, color, align = 'left', weight = 400, tracking = -0.012, maxWidth = Infinity, min = 0.5 }) {
  if (!text) return 0;
  const { label, width } = fitLabel(text, size, maxWidth, min, (value, corpo) => {
    ctx.font = fontString(FONTS.geist, corpo, { weight });
    setSpacing(ctx, corpo * tracking);
    return ctx.measureText(value).width;
  });
  ctx.fillStyle = color;
  ctx.fillText(label, align === 'center' ? x - width / 2 : align === 'right' ? x - width : x, baseline);
  setSpacing(ctx, 0);
  return width;
}

/** Numero a puntini (Doto), centrato in verticale su `cy`. Restituisce la larghezza. */
function dotted(ctx, text, { x, cy, size, color, align = 'left' }) {
  ctx.font = fontString(FONTS.doto, size, { weight: 900 });
  setSpacing(ctx, 0);
  const width = ctx.measureText(text).width;
  const start = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;
  ctx.fillStyle = color;
  // Le cifre occupano 7 moduli su 10: 0,35 del corpo sopra e sotto il centro.
  ctx.fillText(text, start, cy + size * 0.35);
  return width;
}

/** Casella con il numero, come accanto alle etichette del sito. */
function tagBox(ctx, text, { x, cy, em, color }) {
  const w = TAG.w * em;
  const h = TAG.h * em;
  ctx.strokeStyle = color;
  ctx.lineWidth = hairline(em);
  ctx.strokeRect(x, cy - h / 2, w, h);
  mono(ctx, text, { x: x + w / 2 + MONO * em * 0.02, cy, size: MONO * em * 0.96, color, align: 'center', spacing: 0.04 });
  return w;
}

/* ---------- Sfere ---------- */

const PORCELAIN = [[0, '#FFFFFF'], [0.22, '#FBFBFA'], [0.52, '#E7E7E3'], [0.8, '#C9C9C4'], [1, '#B2B2AD']];
const LACQUER = [[0, '#8A8A88'], [0.11, '#3A3A39'], [0.34, '#151515'], [0.62, '#050505'], [1, '#000000']];

/** Ombra interna di un cerchio: un anello nascosto proietta la sua ombra dentro. */
function innerShadow(ctx, cx, cy, r, { x, y, blur, color }) {
  const scale = currentScale(ctx);
  const ring = new Path2D();
  ring.rect(cx - r * 4, cy - r * 4, r * 8, r * 8);
  ring.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.save();
  ctx.beginPath();
  ctx.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.clip();
  ctx.shadowColor = color;
  ctx.shadowBlur = blur * scale;
  ctx.shadowOffsetX = x * scale;
  ctx.shadowOffsetY = y * scale;
  ctx.fillStyle = '#000';
  ctx.fill(ring, 'evenodd');
  ctx.restore();
}

/** Sfera bianca di porcellana o nera laccata, illuminata dall'alto a sinistra. */
function ball(ctx, { x, y, d }, kind) {
  const r = d / 2;
  const black = kind === 'black';
  const fx = x - r + d * (black ? 0.34 : 0.32);
  const fy = y - r + d * (black ? 0.28 : 0.26);
  const body = ctx.createRadialGradient(fx, fy, 0, fx, fy, Math.hypot(x + r - fx, y + r - fy));
  for (const [offset, color] of black ? LACQUER : PORCELAIN) body.addColorStop(offset, color);
  ctx.save();
  ctx.fillStyle = body;
  ctx.beginPath();
  ctx.arc(x, y, r, 0, Math.PI * 2);
  ctx.fill();
  if (black) {
    innerShadow(ctx, x, y, r, { x: -0.074 * d, y: -0.103 * d, blur: 0.22 * d, color: 'rgba(0,0,0,0.55)' });
    innerShadow(ctx, x, y, r, { x: 0.059 * d, y: 0.074 * d, blur: 0.162 * d, color: 'rgba(255,255,255,0.06)' });
  } else {
    innerShadow(ctx, x, y, r, { x: -0.064 * d, y: -0.082 * d, blur: 0.164 * d, color: 'rgba(0,0,0,0.10)' });
  }
  ctx.restore();
}

/** Ombra a terra: un'ellisse sfumata poco sotto la sfera, come se galleggiasse. */
function floorShadow(ctx, { x, y, d }, dark) {
  const rx = 0.44 * d;
  const ry = 0.095 * d;
  ctx.save();
  ctx.translate(x, y + 0.67 * d);
  ctx.scale(1, ry / rx);
  const shade = ctx.createRadialGradient(0, 0, 0, 0, 0, rx);
  shade.addColorStop(0, dark ? 'rgba(0,0,0,0.6)' : 'rgba(20,20,18,0.2)');
  shade.addColorStop(0.45, dark ? 'rgba(0,0,0,0.34)' : 'rgba(20,20,18,0.11)');
  shade.addColorStop(1, 'rgba(20,20,18,0)');
  ctx.fillStyle = shade;
  ctx.fillRect(-rx, -rx, rx * 2, rx * 2);
  ctx.restore();
}

/** Il punto blu in orbita attorno a una sfera. */
function satellite(ctx, cx, cy, radius, angle, d, accent) {
  const x = cx + Math.cos(angle) * radius;
  const y = cy + Math.sin(angle) * radius;
  const r = d / 2;
  const fx = x - r + d * 0.34;
  const fy = y - r + d * 0.28;
  const glow = ctx.createRadialGradient(fx, fy, 0, fx, fy, Math.hypot(x + r - fx, y + r - fy));
  glow.addColorStop(0, '#DDE6FF');
  glow.addColorStop(0.34, accent);
  glow.addColorStop(0.74, accent);
  glow.addColorStop(1, '#0735C2');
  ctx.save();
  ctx.fillStyle = glow;
  ctx.beginPath();
  ctx.arc(x, y, r, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/* ---------- Sfondo (nella cache) ---------- */

export function paintDots(ctx, s, fmt, seed, pageIndex, row) {
  const t = s.template;
  const g = dotsLayout(t, fmt, row);
  const { em } = g;
  const dark = s.dark;
  const tn = tone(dark);
  // Numero stabile tra 0 e 1 per questa pagina: sposta il punto blu lungo l'orbita.
  const pick = (name) => (hashString(`${seed}|${t.id}|${name}|${pageIndex}`) % 1000) / 1000;
  const black = (ball_, angle) => {
    floorShadow(ctx, ball_, dark);
    ball(ctx, ball_, 'black');
    satellite(ctx, ball_.x, ball_.y, ball_.d * 0.76, angle, Math.max(ball_.d * 0.105, em * 0.3), tn.accent);
  };
  const white = (ball_) => {
    floorShadow(ctx, ball_, dark);
    ball(ctx, ball_, 'white');
  };

  if (t.scene !== 'puntini' && t.scene !== 'sipario') paintGrid(ctx, g, tn);

  switch (t.scene) {
    case 'porcellana':
      white(g.white);
      black(g.black, (100 + pick('orbita') * 70) * DEG);
      break;
    case 'parola':
      black(g.black, (110 + pick('orbita') * 90) * DEG);
      break;
    case 'passo':
      paintArc(ctx, g, tn, pageIndex);
      white(g.white);
      black(g.black, (-80 + pick('orbita') * 100) * DEG);
      break;
    case 'figura':
      white(g.white);
      paintPlate(ctx, g, dark, seeded(seed, t.id, 'vene', pageIndex));
      break;
    case 'messaggio':
      white(g.white);
      black(g.black, (-150 + pick('orbita') * 60) * DEG);
      break;
    case 'bozza':
      white(g.white);
      black(g.black, (-60 + pick('orbita') * 60) * DEG);
      paintDraft(ctx, g, tn, 0.38 + pick('penna') * 0.3);
      break;
    case 'quadrante':
      white(g.white);
      paintDial(ctx, g, tn);
      break;
    case 'retino':
      paintHalftone(ctx, g, tn, dark, pick('punto'));
      break;
    case 'sipario':
      if (dark) glowUnder(ctx, g.white);
      white(g.white);
      break;
    default:
      break;
  }
}

/** Griglia di linee sottili (tre colonne, sei in orizzontale) con i crocini agli angoli. */
function paintGrid(ctx, g, tn) {
  const { W, H, em, left, right, wide } = g;
  const columns = wide ? 6 : 3;
  const w = hairline(em) * 0.85;
  ctx.save();
  ctx.fillStyle = tn.line(0.08);
  for (let k = 0; k <= columns; k += 1) ctx.fillRect(left + ((W - left * 2) * k) / columns - w / 2, 0, w, H);
  ctx.fillStyle = tn.line(0.45);
  const arm = 0.27 * em;
  for (const x of [left, right]) {
    for (const y of g.crosses) {
      ctx.fillRect(x - arm, y - w / 2, arm * 2, w);
      ctx.fillRect(x - w / 2, y - arm, w, arm * 2);
    }
  }
  ctx.restore();
}

/** Arco dei passi: un grande cerchio sottile con le tacche, che gira a ogni pagina. */
function paintArc(ctx, g, tn, pageIndex) {
  const { arc, em } = g;
  const step = (14 / 470) * (180 / Math.PI);
  ctx.save();
  ctx.translate(arc.x, arc.y);
  ctx.lineWidth = hairline(em) * 0.9;
  ctx.strokeStyle = tn.line(0.3);
  ctx.beginPath();
  ctx.arc(0, 0, arc.r, 0, Math.PI * 2);
  ctx.stroke();
  ctx.strokeStyle = tn.line(0.38);
  ctx.beginPath();
  const half = 0.0065 * arc.r;
  for (let angle = -70 - ((16 * pageIndex) % step); angle <= 70; angle += step) {
    const a = (arc.from + angle) * DEG;
    ctx.moveTo(Math.cos(a) * (arc.r - half), Math.sin(a) * (arc.r - half));
    ctx.lineTo(Math.cos(a) * (arc.r + half), Math.sin(a) * (arc.r + half));
  }
  ctx.stroke();
  ctx.restore();
}

/** Lastra di marmo nero incorniciata dai segni di taglio, come una fotografia stampata. */
function paintPlate(ctx, g, dark, rand) {
  const { panel: p, em } = g;
  ctx.save();
  ctx.fillStyle = dark ? '#141414' : INK;
  ctx.fillRect(p.x, p.y, p.w, p.h);
  // Luce morbida dall'alto a sinistra, come sulla lacca.
  const light = ctx.createRadialGradient(p.x + p.w * 0.22, p.y + p.h * 0.1, 0, p.x + p.w * 0.22, p.y + p.h * 0.1, Math.hypot(p.w, p.h) * 0.8);
  light.addColorStop(0, 'rgba(255,255,255,0.13)');
  light.addColorStop(0.35, 'rgba(255,255,255,0.045)');
  light.addColorStop(1, 'rgba(255,255,255,0)');
  ctx.fillStyle = light;
  ctx.fillRect(p.x, p.y, p.w, p.h);
  ctx.save();
  ctx.beginPath();
  ctx.rect(p.x, p.y, p.w, p.h);
  ctx.clip();
  paintVeins(ctx, p, 1, rand, true);
  ctx.restore();
  ctx.strokeStyle = dark ? rgba(CARTA, 0.55) : INK;
  ctx.lineWidth = hairline(em);
  const out = 0.5 * em;
  const arm = 0.72 * em;
  ctx.beginPath();
  for (const [x, dx] of [[p.x - out, 1], [p.x + p.w + out, -1]]) {
    for (const [y, dy] of [[p.y - out, 1], [p.y + p.h + out, -1]]) {
      ctx.moveTo(x + arm * dx, y);
      ctx.lineTo(x, y);
      ctx.lineTo(x, y + arm * dy);
    }
  }
  ctx.stroke();
  ctx.restore();
}

/** Scheda bianca con bordo sottile e ombra lunga. */
function paintCard(ctx, { x, y, w, h }, em, tn, dark) {
  const scale = currentScale(ctx);
  const path = roundedPath({ x, y, w, h }, 1.35 * em);
  ctx.save();
  ctx.shadowColor = dark ? 'rgba(0,0,0,0.6)' : 'rgba(20,20,18,0.2)';
  ctx.shadowBlur = 3.4 * em * scale;
  ctx.shadowOffsetY = 1.5 * em * scale;
  ctx.fillStyle = tn.card;
  ctx.fill(path);
  ctx.restore();
  ctx.save();
  ctx.fillStyle = tn.card;
  ctx.fill(path);
  ctx.strokeStyle = tn.rule;
  ctx.lineWidth = hairline(em);
  ctx.stroke(path);
  ctx.restore();
}

/** Testata di una scheda: linea sotto e tre puntini a destra. */
function cardHead(ctx, { x, y, w }, head, em, tn) {
  ctx.save();
  ctx.fillStyle = tn.rule;
  ctx.fillRect(x, y + head, w, hairline(em));
  ctx.fillStyle = tn.faint;
  for (let i = 0; i < 3; i += 1) {
    ctx.beginPath();
    ctx.arc(x + w - 1.15 * em - i * 0.42 * em, y + head / 2, 0.13 * em, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

/** Bozza: il riquadro che si disegna da solo, con la penna blu ferma a metà dell'ultimo lato. */
function paintDraft(ctx, g, tn, progress) {
  const { card, frame: f, em } = g;
  paintCard(ctx, card, em, tn, tn.fg === CARTA);
  cardHead(ctx, card, card.head, em, tn);
  const penY = f.y + f.h * (1 - progress);
  ctx.save();
  ctx.strokeStyle = tn.fg;
  ctx.lineWidth = hairline(em) * 1.15;
  ctx.lineJoin = 'miter';
  ctx.beginPath();
  ctx.moveTo(f.x, f.y);
  ctx.lineTo(f.x + f.w, f.y);
  ctx.lineTo(f.x + f.w, f.y + f.h);
  ctx.lineTo(f.x, f.y + f.h);
  ctx.lineTo(f.x, penY);
  ctx.stroke();
  ctx.fillStyle = tn.accent;
  ctx.beginPath();
  ctx.arc(f.x, penY, 0.2 * em, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

/** Quadrante: anello sottile, tacche fini e dodici tacche delle ore. */
function paintDial(ctx, g, tn) {
  const { dial, em } = g;
  const { x, y, r } = dial;
  ctx.save();
  ctx.translate(x, y);
  ctx.strokeStyle = tn.line(0.35);
  ctx.lineWidth = hairline(em) * 0.9;
  ctx.beginPath();
  ctx.arc(0, 0, r, 0, Math.PI * 2);
  ctx.stroke();
  for (let i = 0; i < 72; i += 1) {
    const hour = i % 6 === 0;
    const a = i * 5 * DEG;
    const from = r * (hour ? 0.895 : 0.92);
    const to = r * (hour ? 0.985 : 0.965);
    ctx.strokeStyle = hour ? tn.fg : tn.line(0.36);
    ctx.lineWidth = hour ? 0.013 * r : hairline(em) * 0.9;
    ctx.beginPath();
    ctx.moveTo(Math.cos(a) * from, Math.sin(a) * from);
    ctx.lineTo(Math.cos(a) * to, Math.sin(a) * to);
    ctx.stroke();
  }
  ctx.restore();
}

/** Sfera a retino: punti più grandi dove c'è ombra. Uno è blu. */
function paintHalftone(ctx, g, tn, dark, pick) {
  const { halftone: h, em } = g;
  const r = h.d / 2;
  const step = h.d / 40;
  const light = { x: -0.5, y: -0.62, z: 0.605 };
  const dots = [];
  const half = Math.ceil(r / step);
  for (let i = -half; i <= half; i += 1) {
    for (let j = -half; j <= half; j += 1) {
      const nx = (i * step) / r;
      const ny = (j * step) / r;
      const d2 = nx * nx + ny * ny;
      if (d2 > 0.985) continue;
      const nz = Math.sqrt(1 - d2);
      const lambert = nx * light.x + ny * light.y + nz * light.z;
      // Luce riflessa dal basso a destra: il bordo in ombra torna un po' più chiaro.
      const bounce = Math.max(0, nx * 0.6 + ny * 0.7) * (1 - nz) * 0.42;
      const shade = Math.min(1, Math.max(0, 0.93 - Math.max(0, lambert) * 1.02 - bounce));
      const amount = dark ? 1 - shade : shade;
      // Il punto di luce resta vuoto; il resto ha almeno un puntino, così la sagoma si chiude.
      if (dark ? amount < 0.03 : lambert > 0.95) continue;
      const size = Math.max(0.11, Math.sqrt(amount) * 0.56) * step;
      dots.push({ x: h.x + i * step, y: h.y + j * step, size, lit: lambert });
    }
  }
  ctx.save();
  ctx.fillStyle = tn.fg;
  ctx.beginPath();
  for (const dot of dots) {
    ctx.moveTo(dot.x + dot.size, dot.y);
    ctx.arc(dot.x, dot.y, dot.size, 0, Math.PI * 2);
  }
  // Ombra a terra, anche lei a retino.
  const sy = h.y + 0.62 * h.d;
  for (let i = -half; i <= half; i += 1) {
    for (let j = -4; j <= 4; j += 1) {
      const d = Math.hypot((i * step) / (0.4 * h.d), (j * step) / (0.075 * h.d));
      const size = (1 - d) * step * 0.3;
      if (size < step * 0.05) continue;
      const x = h.x + i * step;
      const y = sy + j * step;
      ctx.moveTo(x + size, y);
      ctx.arc(x, y, size, 0, Math.PI * 2);
    }
  }
  ctx.fill();
  // Il punto blu, nella parte illuminata e dentro al foglio.
  const candidates = dots.filter((dot) => dot.lit > 0.62 && dot.lit < 0.86 && dot.x < g.W - 1.2 * em && dot.y > g.oy + 1.2 * em && dot.x > h.x - r * 0.8);
  const chosen = candidates[Math.floor(pick * candidates.length)] ?? dots[0];
  if (chosen) {
    ctx.fillStyle = tn.accent;
    ctx.beginPath();
    ctx.arc(chosen.x, chosen.y, step * 0.62, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

/** Alone tenue attorno alla sfera bianca sul nero. */
function glowUnder(ctx, { x, y, d }) {
  const r = d * 1.7;
  const glow = ctx.createRadialGradient(x, y, d * 0.4, x, y, r);
  glow.addColorStop(0, 'rgba(255,255,255,0.10)');
  glow.addColorStop(0.4, 'rgba(255,255,255,0.03)');
  glow.addColorStop(1, 'rgba(255,255,255,0)');
  ctx.save();
  ctx.fillStyle = glow;
  ctx.fillRect(x - r, y - r, r * 2, r * 2);
  ctx.restore();
}

/* ---------- Sotto al testo (dipende dal corpo e dalle righe) ---------- */

/** Le righe a puntini stanno tutte sulla stessa griglia di pixel (1/10 del corpo), anche dopo uno stacco. */
export function snapToPixels(layout) {
  const first = layout.lines[0];
  if (!first) return;
  const cell = layout.size / 10;
  for (const line of layout.lines) line.y = first.y + Math.round((line.y - first.y) / cell) * cell;
}

/** Cosa si disegna tra lo sfondo e il testo: puntini spenti, nuvoletta, parola grande. */
export function drawDotsBehind(ctx, s, g, { layout, block, parts, align, lang }) {
  const t = s.template;
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  if (t.scene === 'puntini') drawUnlit(ctx, s, g, layout, parts);
  if (t.scene === 'messaggio') drawChat(ctx, s, g, { block, parts, align, lang });
  ctx.restore();
}

/** Puntini spenti su tutto il foglio, allineati ai pixel delle lettere; si fermano attorno alle etichette. */
function drawUnlit(ctx, s, g, layout, parts) {
  const first = layout.lines[0];
  const cell = layout.size / 10;
  if (!first || cell < 2.5 || s.font !== FONTS.doto) return;
  const { W, H, em } = g;
  const scale = currentScale(ctx);
  // Una mattonella di 8×8 punti, disegnata alla risoluzione giusta e poi ripetuta.
  const count = 8;
  const px = Math.max(16, Math.round(cell * count * scale));
  const tile = document.createElement('canvas');
  tile.width = px;
  tile.height = px;
  const tx = tile.getContext('2d');
  tx.fillStyle = tone(s.dark).fg;
  const unit = px / count;
  for (let i = 0; i < count; i += 1) {
    for (let j = 0; j < count; j += 1) {
      tx.beginPath();
      tx.arc((i + 0.5) * unit, (j + 0.5) * unit, unit * 0.13, 0, Math.PI * 2);
      tx.fill();
    }
  }
  const fill = ctx.createPattern(tile, 'repeat');
  // Il primo pixel di una lettera comincia all'inizio della riga; la linea di base è un bordo della griglia.
  fill.setTransform(new DOMMatrix().translate(first.x, first.y).scale((cell * count) / px));
  const clear = new Path2D();
  clear.rect(0, 0, W, H);
  // Le etichette, in alto e in basso, restano su carta pulita.
  if (s.runningHead) clear.rect(0, 0, W, g.top - 0.15 * em);
  if (parts && s.template.author === 'foot') clear.rect(0, g.floor - footHeight(parts, em) + 0.75 * em, W, H);
  else if (g.floor < g.bottom) clear.rect(0, g.floor + 0.3 * em, W, H);
  ctx.save();
  ctx.clip(clear, 'evenodd');
  ctx.globalAlpha = s.dark ? 0.3 : 0.26;
  ctx.fillStyle = fill;
  ctx.fillRect(0, 0, W, H);
  ctx.restore();
}

/** Chat: la citazione è il messaggio dell'autore, nella nuvoletta blu. La scheda cresce con il testo. */
function drawChat(ctx, s, g, { block, parts, align, lang }) {
  const { em, card } = g;
  const tn = tone(s.dark);
  const text = { x: block.left - CHAT.padX * em, y: block.top - CHAT.padY * em, w: block.right - block.left + CHAT.padX * 2 * em, h: block.bottom - block.top + CHAT.padY * 2 * em };
  const y = text.y - (CHAT.head + CHAT.gap + CHAT.ask + CHAT.near) * em;
  const sheet = { x: card.x, y, w: card.w, h: text.y + text.h + (CHAT.gap + CHAT.field + CHAT.end) * em - y };
  const head = CHAT.head * em;
  const pad = 0.95 * em;
  paintCard(ctx, sheet, em, tn, s.dark);
  cardHead(ctx, sheet, head, em, tn);

  // Testata: iniziale su una sfera nera, nome, opera.
  const name = parts?.author || parts?.work || '';
  const cy = y + head / 2;
  const maxWidth = card.w - pad * 2 - 2.4 * em;
  if (name) {
    const d = 1.6 * em;
    ball(ctx, { x: card.x + pad + d / 2, y: cy, d }, 'black');
    dotted(ctx, [...name][0].toUpperCase(), { x: card.x + pad + d / 2 + 0.03 * em, cy, size: 0.92 * em, color: '#FFFFFF', align: 'center' });
    const x = card.x + pad + d + 0.55 * em;
    const both = parts.author && parts.work;
    plain(ctx, name, { x, baseline: cy + (both ? -0.08 : 0.28) * em, size: 0.82 * em, weight: 500, color: tn.fg, maxWidth: maxWidth - d - 0.55 * em, min: 0.7 });
    if (both) mono(ctx, parts.work, { x, cy: cy + 0.5 * em, size: 0.46 * em, color: tn.muted, maxWidth: maxWidth - d - 0.55 * em, min: 0.88 });
  } else {
    mono(ctx, lang === 'en' ? 'Message' : 'Messaggio', { x: card.x + pad, cy, size: MONO * em, color: tn.muted, dot: tn.accent, maxWidth });
  }

  // La domanda: una nuvoletta grigia con le righe segnaposto, dalla parte opposta alla risposta.
  const mine = align === 'right';
  const ask = { w: 6.6 * em, h: CHAT.ask * em, y: y + head + CHAT.gap * em };
  ask.x = mine ? card.x + pad : card.x + card.w - pad - ask.w;
  const r = 1.05 * em;
  const near = 0.32 * em;
  ctx.fillStyle = s.dark ? '#202020' : '#EFEFEC';
  ctx.fill(bubble(ask, r, near, mine ? 'left' : 'right'));
  ctx.fillStyle = s.dark ? '#4A4A48' : '#D3D3CF';
  for (const [i, k] of [[0, 1], [1, 0.68]]) ctx.fill(roundedPath({ x: ask.x + 0.8 * em, y: ask.y + (0.62 + i * 0.57) * em, w: (ask.w - 1.6 * em) * k, h: 0.34 * em }, 0.17 * em));

  // La risposta: la citazione.
  ctx.fillStyle = ACCENT;
  ctx.fill(bubble(text, Math.min(1.2 * em, text.h / 2), near, mine ? 'right' : 'left'));

  // Campo da riempire: linea tratteggiata e tasto invia.
  const field = { x: card.x + pad, y: text.y + text.h + CHAT.gap * em, w: card.w - pad * 2, h: CHAT.field * em };
  ctx.strokeStyle = tn.rule;
  ctx.lineWidth = hairline(em);
  ctx.stroke(roundedPath(field, field.h / 2));
  const knob = field.h / 2 - 0.27 * em;
  const midY = field.y + field.h / 2;
  const kx = field.x + field.w - field.h / 2;
  ctx.strokeStyle = tn.faint;
  ctx.setLineDash([0.13 * em, 0.22 * em]);
  ctx.beginPath();
  ctx.moveTo(field.x + 1.1 * em, midY);
  ctx.lineTo(kx - knob - 0.6 * em, midY);
  ctx.stroke();
  ctx.setLineDash([]);
  ctx.fillStyle = tn.fg;
  ctx.beginPath();
  ctx.arc(kx, midY, knob, 0, Math.PI * 2);
  ctx.fill();
  arrowIcon(ctx, kx, midY, knob * 0.88, s.dark ? INK : '#FFFFFF');
}

/** Nuvoletta con l'angolo stretto dalla parte di chi parla. */
function bubble({ x, y, w, h }, r, tight, side) {
  const path = new Path2D();
  const radii = side === 'left' ? [r, r, r, tight] : [r, r, tight, r];
  if (path.roundRect) path.roundRect(x, y, w, h, radii);
  else path.rect(x, y, w, h);
  return path;
}

/** Freccia verso destra, centrata; `size` è la larghezza del disegno. */
function arrowIcon(ctx, cx, cy, size, color) {
  const k = size / 24;
  ctx.save();
  ctx.translate(cx - 12 * k, cy - 12 * k);
  ctx.scale(k, k);
  ctx.strokeStyle = color;
  ctx.lineWidth = 2.2;
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';
  ctx.stroke(new Path2D('M4 12h16M13.5 5.5 20 12l-6.5 6.5'));
  ctx.restore();
}

/** Parola grande dietro a tutto: a puntini, appena visibile. Sulla lastra e nella bozza resta dentro al riquadro. */
export function drawDotsGhost(ctx, s, g, word) {
  const { lead, trail } = punctuationSpan(word);
  const core = word.slice(lead, word.length - trail);
  if (!core) return;
  const inside = g.panel ?? g.frame;
  const dark = s.dark || Boolean(g.panel);
  const x = inside ? inside.x + 0.6 * g.em : g.left;
  const limit = (inside ? inside.w : g.W) * 1.06;
  let size = 9 * g.em;
  ctx.save();
  if (inside) {
    ctx.beginPath();
    ctx.rect(inside.x, inside.y, inside.w, inside.h);
    ctx.clip();
  }
  setSpacing(ctx, 0);
  ctx.font = fontString(FONTS.doto, size, { weight: 900 });
  const width = ctx.measureText(core).width;
  if (width > limit) size *= limit / width;
  ctx.font = fontString(FONTS.doto, size, { weight: 900 });
  ctx.globalCompositeOperation = 'source-over';
  ctx.fillStyle = tone(dark).line(dark ? 0.13 : 0.08);
  ctx.fillText(core, x - 0.02 * size, inside ? inside.y + inside.h - 0.26 * size : g.bottom - 0.12 * size);
  ctx.restore();
}

/* ---------- Autore ---------- */

export function drawDotsAuthor(ctx, s, g, parts, { block, box, align, pageIndex }) {
  const t = s.template;
  const { em } = g;
  const tn = tone(s.dark);
  const size = MONO * em;
  const anchor = align === 'center' ? 'center' : align === 'right' ? 'right' : 'left';
  const ax = anchor === 'center' ? box.x + box.w / 2 : anchor === 'right' ? box.x + box.w : box.x;
  const row = size * 1.75;
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  ctx.textBaseline = 'alphabetic';
  ctx.textAlign = 'left';

  switch (t.author) {
    case 'tag': {
      // Casella con il numero della pagina e autore sopra al testo; l'opera sotto, in grigio.
      const label = parts.author || parts.work;
      const cy = block.top - (TAG.gap + TAG.h / 2) * em;
      const gap = 0.55 * em;
      const room = box.w - TAG.w * em - gap;
      ctx.font = fontString(FONTS.mono, size, { weight: 500 });
      const width = Math.min(room, spacedWidth(ctx, label.toUpperCase(), size * 0.08));
      const total = TAG.w * em + gap + width;
      const x = anchor === 'center' ? ax - total / 2 : anchor === 'right' ? ax - total : ax;
      tagBox(ctx, two(pageIndex + 1), { x: x + hairline(em) / 2, cy, em, color: tn.fg });
      mono(ctx, label, { x: x + TAG.w * em + gap, cy, size, color: tn.muted, maxWidth: room });
      if (parts.author && parts.work) plain(ctx, parts.work, { x: ax, baseline: block.bottom + 1.05 * em + 0.8 * em, size: 0.92 * em, color: tn.muted, align: anchor, maxWidth: box.w });
      break;
    }
    case 'under': {
      let cy = block.bottom + 1.5 * em + size * 0.6;
      if (parts.author) {
        mono(ctx, parts.author, { x: ax, cy, size, color: tn.fg, align: anchor, maxWidth: box.w, dot: t.scene === 'quadrante' ? null : tn.accent });
        cy += row;
      }
      if (parts.work) mono(ctx, parts.work, { x: ax, cy, size, color: tn.muted, align: anchor, maxWidth: box.w });
      break;
    }
    case 'foot': {
      let cy = g.floor - (monoRows(parts) - 1) * row - size * 0.4;
      if (parts.author) {
        mono(ctx, parts.author, { x: g.left, cy, size, color: tn.fg, maxWidth: g.right - g.left, dot: tn.accent });
        cy += row;
      }
      if (parts.work) mono(ctx, parts.work, { x: g.left, cy, size, color: tn.muted, maxWidth: g.right - g.left });
      break;
    }
    case 'proof': {
      // Come le prove del sito: linea nera sopra, il nome in Geist, il dettaglio in grigio.
      const y = g.floor - (PROOF - 1.1) * em;
      ctx.fillStyle = tn.fg;
      ctx.fillRect(g.left, y, g.right - g.left, hairline(em));
      const first = parts.author || parts.work;
      plain(ctx, first, { x: g.left, baseline: y + 1.3 * em, size: 0.95 * em, weight: 500, color: tn.fg, maxWidth: g.right - g.left });
      if (parts.author && parts.work) mono(ctx, parts.work, { x: g.left, cy: y + 2.08 * em, size, color: tn.muted, maxWidth: g.right - g.left });
      break;
    }
    case 'caption': {
      const { panel: p } = g;
      const first = p.y + p.h + 1.35 * em;
      const width = p.w - 5 * em;
      mono(ctx, parts.author || parts.work, { x: p.x, cy: first, size, color: tn.fg, maxWidth: width });
      if (parts.author && parts.work) mono(ctx, parts.work, { x: p.x, cy: first + row, size, color: tn.muted, maxWidth: p.w, dot: tn.accent });
      break;
    }
    case 'draft': {
      const { card } = g;
      const cy = card.y + card.head / 2;
      mono(ctx, parts.author || parts.work, { x: card.x + 1.2 * em, cy, size, color: tn.fg, maxWidth: card.w - 5 * em, dot: tn.accent });
      if (parts.author && parts.work) mono(ctx, parts.work, { x: card.x + 1.2 * em, cy: card.y + card.h - card.foot / 2, size, color: tn.muted, maxWidth: card.w - 7.6 * em });
      break;
    }
    default:
      // Nella chat autore e opera stanno nella testata (vedi drawChat).
      break;
  }
  ctx.restore();
}

/* ---------- Dettagli: numeri, tappe, contatore, firma, pillola ---------- */

export function drawDotsDetails(ctx, s, g, { pageIndex, total, doc, lang, parts, showAuthor }) {
  const t = s.template;
  const { em, left, right, top, bottom, W } = g;
  const tn = tone(s.dark);
  const size = MONO * em;
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  ctx.textBaseline = 'alphabetic';
  ctx.textAlign = 'left';

  if (t.scene === 'passo') {
    drawStations(ctx, g, tn, s.paper.base, pageIndex, total);
    dotted(ctx, two(pageIndex + 1), { x: g.number.x, cy: g.number.y, size: g.number.size, color: tn.fg, align: g.number.align });
  }
  if (t.scene === 'quadrante') drawProgress(ctx, g, tn, s, pageIndex, total, doc.seed ?? 1);
  if (t.scene === 'figura') {
    const { panel: p, black } = g;
    ball(ctx, black, 'black');
    satellite(ctx, black.x, black.y, black.d * 0.7, (150 + ((doc.seed ?? 1) % 40)) * DEG, Math.max(black.d * 0.105, 0.3 * em), ACCENT_DARK);
    mono(ctx, `Fig. ${two(pageIndex + 1)}`, { x: p.x + p.w, cy: p.y + p.h + 1.35 * em, size, color: tn.muted, align: 'right' });
  }
  if (t.scene === 'bozza') {
    const { card } = g;
    if (!showAuthor) mono(ctx, lang === 'en' ? 'Draft' : 'Bozza', { x: card.x + 1.2 * em, cy: card.y + card.head / 2, size, color: tn.muted, dot: tn.accent });
    mono(ctx, `${lang === 'en' ? 'Draft' : 'Bozza'} ${two(pageIndex + 1)}`, { x: card.x + card.w - 1.2 * em, cy: card.y + card.h - card.foot / 2, size, color: tn.muted, align: 'right' });
  }

  // Testatina: in alto, sulla riga dei crocini; sopra all'arco sta al centro.
  if (s.runningHead) {
    const label = parts?.work || parts?.author || '';
    const middle = t.scene === 'passo' && !g.wide;
    const hasCross = !middle && g.crosses.length > 0 && t.scene !== 'puntini' && t.scene !== 'sipario';
    mono(ctx, label, {
      x: middle ? W / 2 : left + (hasCross ? 0.6 * em : 0),
      cy: top - 0.8 * em,
      size: size * 0.92,
      color: tn.muted,
      align: middle ? 'center' : 'left',
      maxWidth: (right - left) * 0.46,
      min: 0.74,
    });
  }

  // Riga in basso: contatore a sinistra; a destra la pillola con la freccia e la firma.
  const cy = bottom - (ROW / 2) * em;
  let from = left;
  if (s.pageNumber) {
    from += total > 1 ? drawCounter(ctx, { x: left, cy, em, tn, pageIndex, total }) : dotted(ctx, String((doc.pageStart ?? 1) + pageIndex), { x: left, cy, size: 1.15 * em, color: tn.fg });
    from += 0.9 * em;
  }
  let to = right;
  if (s.arrow && total > 1 && pageIndex < total - 1) to -= drawPill(ctx, lang === 'en' ? 'Swipe' : 'Scorri', { right, cy, em, tn, dark: s.dark }) + 0.7 * em;
  const handle = (doc.handle ?? '').trim();
  if (handle) mono(ctx, handle.startsWith('@') ? handle : `@${handle}`, { x: to, cy, size, color: tn.muted, align: 'right', upper: false, spacing: 0.02, maxWidth: Math.max(2 * em, to - from) });
  ctx.restore();
}

/** Contatore come in fondo al sito: numero a puntini, totale in piccolo, un tondino per pagina. */
function drawCounter(ctx, { x, cy, em, tn, pageIndex, total }) {
  let cursor = x + dotted(ctx, two(pageIndex + 1), { x, cy, size: 1.15 * em, color: tn.fg }) + 0.42 * em;
  cursor += mono(ctx, `/ ${two(total)}`, { x: cursor, cy: cy + 0.17 * em, size: MONO * em, color: tn.muted }) + 0.5 * em;
  const r = 0.14 * em;
  ctx.lineWidth = hairline(em);
  for (let i = 0; i < total; i += 1) {
    ctx.beginPath();
    ctx.arc(cursor + r, cy + 0.17 * em, r, 0, Math.PI * 2);
    ctx.strokeStyle = tn.fg;
    ctx.fillStyle = tn.fg;
    if (i <= pageIndex) ctx.fill();
    ctx.stroke();
    cursor += r * 2 + 0.2 * em;
  }
  return cursor - x;
}

/** Pillola nera con il pomello blu: "Scorri" e la freccia. Restituisce la larghezza. */
function drawPill(ctx, label, { right, cy, em, tn, dark }) {
  const h = ROW * em;
  const knob = h - 0.24 * em;
  ctx.font = fontString(FONTS.geist, 0.62 * em, { weight: 500 });
  setSpacing(ctx, 0);
  const textWidth = ctx.measureText(label).width;
  const w = 0.65 * em + textWidth + 0.4 * em + knob + 0.12 * em;
  const x = right - w;
  ctx.fillStyle = tn.fg;
  ctx.fill(roundedPath({ x, y: cy - h / 2, w, h }, h / 2));
  ctx.fillStyle = dark ? INK : CARTA;
  ctx.fillText(label, x + 0.65 * em, capBaseline(ctx, cy));
  const kx = right - 0.12 * em - knob / 2;
  ctx.fillStyle = ACCENT;
  ctx.beginPath();
  ctx.arc(kx, cy, knob / 2, 0, Math.PI * 2);
  ctx.fill();
  arrowIcon(ctx, kx, cy, knob * 0.5, '#FFFFFF');
  return w;
}

/** Tappe dell'arco: una per pagina, quella di adesso è piena. */
function drawStations(ctx, g, tn, paper, pageIndex, total) {
  const { arc, em, wide } = g;
  const r = 0.2 * em;
  for (let i = Math.max(0, pageIndex - 3); i < Math.min(total, pageIndex + 4); i += 1) {
    const offset = (i - pageIndex) * 16;
    // Con l'arco in alto le pagine vanno da sinistra a destra, con l'arco a sinistra dall'alto in basso.
    const a = (arc.from + (wide ? offset : -offset)) * DEG;
    ctx.save();
    ctx.translate(arc.x + Math.cos(a) * arc.r, arc.y + Math.sin(a) * arc.r);
    ctx.beginPath();
    ctx.arc(0, 0, r, 0, Math.PI * 2);
    ctx.fillStyle = i === pageIndex ? tn.fg : paper;
    ctx.fill();
    ctx.strokeStyle = tn.fg;
    ctx.lineWidth = hairline(em) * 1.1;
    ctx.stroke();
    if (i !== pageIndex) {
      ctx.rotate(wide ? a : a - Math.PI / 2);
      if (wide) mono(ctx, two(i + 1), { x: 0.75 * em, cy: 0, size: 0.52 * em, color: tn.muted });
      else mono(ctx, two(i + 1), { x: 0, cy: 0.85 * em, size: 0.52 * em, color: tn.muted, align: 'center' });
    }
    ctx.restore();
  }
}

/** Arco spesso del quadrante: segna a che pagina siamo (da solo, un quinto di giro). */
function drawProgress(ctx, g, tn, s, pageIndex, total, seed) {
  const { dial, black, em } = g;
  const { x, y, r } = dial;
  const start = total > 1 ? -90 : 118 + (seed % 30);
  const sweep = total > 1 ? (360 * (pageIndex + 1)) / total : 79;
  ctx.save();
  ctx.strokeStyle = tn.fg;
  ctx.lineWidth = 0.013 * r;
  ctx.lineCap = 'round';
  ctx.beginPath();
  ctx.arc(x, y, r, start * DEG, (start + sweep) * DEG);
  ctx.stroke();
  ctx.restore();
  floorShadow(ctx, black, s.dark);
  ball(ctx, black, 'black');
  satellite(ctx, x, y, r * 1.0, (38 + (seed % 25)) * DEG, Math.max(0.07 * r, 0.42 * em), tn.accent);
}
