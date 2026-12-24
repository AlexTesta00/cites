// Template Notte e Studio, nello stile di alextesta.space: carta nera con polvere, sfere, orizzonte,
// fumo, vetro, linee con impulso e matrice di punti; etichette in maiuscolo spaziato, richiami,
// contatore, numero di pagina in Bodoni, parola fantasma e riquadro blu.
// Misure in unità di uscita. em = 1/24 del lato di riferimento (la larghezza di un post 4:5),
// così le proporzioni restano le stesse in ogni formato.

import { FONTS, fontString } from './fonts.js';
import { rgba } from './palette.js';
import { currentScale } from './paper.js';
import { fillSpaced } from './decor.js';
import { hashString } from './random.js';
import { punctuationSpan } from './text.js';

const DEG = Math.PI / 180;
export const BLUE = '#0A47FF';
export const BLUE_2 = '#2E62FF';
const PULSE = '#9DB6FF';
const CARTA = '#F2F0EA';
const NERO = '#0B0B0C';

/** Corpo delle etichette, in em. */
export const LABEL = 0.55;
/** Stili dell'autore disegnati qui invece che in render.js. */
export const NIGHT_AUTHORS = new Set(['label', 'bodoni', 'glass', 'callouts']);

export function emOf(W, H) {
  return Math.min(W, H * 0.8) / 24;
}

/** Spaziatura tra le lettere (dove il browser la supporta sul canvas). */
export function setSpacing(ctx, px) {
  if ('letterSpacing' in ctx) ctx.letterSpacing = `${px}px`;
}

/** Misura con cache; imposta carattere e spaziatura a ogni misura, così più misuratori convivono. */
export function measurer(ctx, font, spacing = 0) {
  const cache = new Map();
  return (text) => {
    if (!cache.has(text)) {
      ctx.font = font;
      setSpacing(ctx, spacing);
      cache.set(text, ctx.measureText(text).width);
    }
    return cache.get(text);
  };
}

function tone(dark) {
  return dark
    ? { fg: CARTA, muted: '#A3A19A', soft: '#CFCCC4', line: (a) => rgba(CARTA, a) }
    : { fg: NERO, muted: '#57554F', soft: '#3A3836', line: (a) => rgba(NERO, a * 0.9) };
}

/** Linea sottile, sempre visibile anche nelle miniature. */
export const hairline = (em) => Math.max(1, em * 0.045);

/** Linea di base come nei CSS: il testo centrato in una riga alta `lineHeight`. */
function baselineIn(ctx, top, lineHeight) {
  const m = ctx.measureText('Hg');
  const ascent = m.fontBoundingBoxAscent ?? m.actualBoundingBoxAscent ?? lineHeight * 0.8;
  const descent = m.fontBoundingBoxDescent ?? m.actualBoundingBoxDescent ?? lineHeight * 0.2;
  return top + (lineHeight - (ascent + descent)) / 2 + ascent;
}

export function spacedWidth(ctx, text, spacing) {
  const chars = [...text];
  return chars.reduce((sum, char) => sum + ctx.measureText(char).width, 0) + spacing * Math.max(0, chars.length - 1);
}

/* ---------- Sfondo (nella cache: dipende solo da template, carta, formato, seme e pagina) ---------- */

export function paintNight(ctx, s, fmt, seed, pageIndex) {
  const t = s.template;
  const W = fmt.w;
  const H = fmt.h;
  const em = emOf(W, H);
  const ref = em * 24;
  const dark = s.dark;
  const decor = t.decor;
  // Nelle storie le decorazioni in alto scendono un po': la parte più alta resta sotto l'interfaccia di Instagram.
  const oy = fmt.safe ? fmt.safe.top * 0.5 : 0;
  if (t.haze && dark) paintHaze(ctx, W, H, t.haze);
  if (t.dust) paintDust(ctx, W, H, em, t.dust, t.dustTop, dark, `${seed}|${t.id}|dust|${pageIndex}`);
  if (decor.includes('glass')) paintGlassGlow(ctx, W, H, ref, dark);
  if (decor.includes('horizon')) paintHorizon(ctx, W, H, em, s.paper.base, dark);
  if (decor.includes('sphere')) {
    paintSphere(ctx, W - 0.17 * ref, oy + 0.17 * ref, 0.74 * ref, em, dark, { x: -0.6, y: -0.8, blur: 1.5 }, { y: 1.9, blur: 3.4, spread: 0.6 });
    paintOrbit(ctx, W - 0.2 * ref, oy + 0.2875 * ref, 0.64 * ref, 0.1875 * ref, em, dark);
    const d = 0.07 * ref;
    paintSphere(ctx, W * 0.12 + d / 2, oy + 0.5 * ref + d / 2, d, em, dark, { x: -0.1, y: -0.15, blur: 0.3 });
  }
  if (decor.includes('matrix')) {
    paintMatrix(ctx, W, oy, ref, em, dark);
    const d = 0.13 * ref;
    paintSphere(ctx, W * 0.09 + d / 2, oy + 0.375 * ref + d / 2, d, em, dark, { x: -0.2, y: -0.3, blur: 0.6 }, { y: 0.8, blur: 1.4, spread: 0.3 });
  }
  if (decor.includes('smoke')) paintSmoke(ctx, W, H, dark);
  if (decor.includes('rules')) paintRules(ctx, W, H, em, dark);
  if (decor.includes('pulse')) paintPulse(ctx, W, H, em, fmt);
  if (decor.includes('glass')) paintGlassPane(ctx, glassFrame(W, H, fmt, em), W, H, em, dark);
}

/** Alone morbido: come un radial-gradient(ellipse at x y) dei CSS, grande fino all'angolo più lontano. */
function paintHaze(ctx, W, H, haze) {
  const cx = W * haze.x;
  const cy = H * haze.y;
  const rx = Math.max(cx, W - cx) * Math.SQRT2;
  const ry = Math.max(cy, H - cy) * Math.SQRT2;
  const k = rx / ry;
  ctx.save();
  ctx.translate(cx, cy);
  ctx.scale(1, 1 / k);
  const glow = ctx.createRadialGradient(0, 0, 0, 0, 0, rx);
  glow.addColorStop(0, haze.color);
  glow.addColorStop(haze.stop, NERO);
  glow.addColorStop(1, NERO);
  ctx.fillStyle = glow;
  ctx.fillRect(-cx, -cy * k, W, H * k);
  ctx.restore();
}

/** Polvere: lo stesso generatore del sito (LCG di Park e Miller), con il seme della pagina. */
function paintDust(ctx, W, H, em, count, top, dark, key) {
  let state = (hashString(key) % 2147483646) + 1;
  const next = () => {
    state = (state * 16807) % 2147483647;
    return (state - 1) / 2147483646;
  };
  const n = Math.round((count * W * H) / (1080 * 1350));
  ctx.save();
  ctx.fillStyle = dark ? CARTA : NERO;
  for (let i = 0; i < n; i += 1) {
    const z = next();
    const alpha = Math.min(0.9, (0.14 + next() * 0.5) * (1 - 0.45 * z));
    const x = next() * W;
    const y = next() * H * top;
    const r = ((0.035 + z * z * 0.12) * em) / 2;
    ctx.globalAlpha = dark ? alpha : alpha * 0.5;
    ctx.beginPath();
    ctx.arc(x, y, r, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.restore();
}

const SPHERE_DARK = ['#3a3a3f', '#232327', '#141416', '#0c0c0d', '#0b0b0c'];
const SPHERE_LIGHT = ['#ffffff', '#f3f1eb', '#e3e0d8', '#d5d1c7', '#cfcbc0'];

/** Sfera opaca illuminata dall'alto a sinistra, con ombra interna e (facoltativa) ombra portata. */
function paintSphere(ctx, cx, cy, d, em, dark, inset, drop) {
  const r = d / 2;
  const scale = currentScale(ctx);
  ctx.save();
  if (drop) {
    ctx.save();
    ctx.shadowColor = dark ? 'rgba(0,0,0,0.7)' : 'rgba(60,48,30,0.22)';
    ctx.shadowBlur = drop.blur * em * scale;
    ctx.shadowOffsetY = drop.y * em * scale;
    ctx.fillStyle = dark ? NERO : '#e8e5dd';
    ctx.beginPath();
    ctx.arc(cx, cy, Math.max(1, r - drop.spread * em), 0, Math.PI * 2);
    ctx.fill();
    ctx.restore();
  }
  const fx = cx - r + d * 0.32;
  const fy = cy - r + d * 0.26;
  const body = ctx.createRadialGradient(fx, fy, 0, fx, fy, Math.hypot(d * 0.68, d * 0.74));
  const stops = dark ? SPHERE_DARK : SPHERE_LIGHT;
  [0, 0.24, 0.55, 0.78, 1].forEach((offset, i) => body.addColorStop(offset, stops[i]));
  const circle = new Path2D();
  circle.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.fillStyle = body;
  ctx.fill(circle);
  // Ombra interna: un anello attorno alla sfera, nascosto, proietta la sua ombra dentro di essa.
  ctx.clip(circle);
  const ring = new Path2D();
  ring.rect(cx - d * 2, cy - d * 2, d * 4, d * 4);
  ring.arc(cx, cy, r, 0, Math.PI * 2);
  ctx.shadowColor = dark ? 'rgba(0,0,0,0.55)' : 'rgba(70,56,36,0.22)';
  ctx.shadowBlur = inset.blur * em * scale;
  ctx.shadowOffsetX = inset.x * em * scale;
  ctx.shadowOffsetY = inset.y * em * scale;
  ctx.fillStyle = '#000';
  ctx.fill(ring, 'evenodd');
  ctx.restore();
}

function paintOrbit(ctx, cx, cy, rx, ry, em, dark) {
  ctx.save();
  ctx.translate(cx, cy);
  ctx.rotate(-16 * DEG);
  ctx.strokeStyle = dark ? rgba(CARTA, 0.1) : rgba(NERO, 0.12);
  ctx.lineWidth = hairline(em);
  ctx.beginPath();
  ctx.ellipse(0, 0, rx, ry, 0, 0, Math.PI * 2);
  ctx.stroke();
  ctx.restore();
}

/** Orizzonte: un pianeta enorme che sorge dal basso, con il bordo acceso di blu. */
function paintHorizon(ctx, W, H, em, base, dark) {
  const top = H * 0.66;
  const rx = W * 0.95;
  const ry = W * 0.875;
  const cx = W / 2;
  const cy = top + ry;
  const scale = currentScale(ctx);

  // Alone blu nel cielo, appena sopra l'orizzonte.
  ctx.save();
  const gx = W * 0.85;
  const gy = W * 0.884;
  ctx.translate(cx, top + W * 0.175);
  ctx.scale(1, gy / gx);
  const sky = ctx.createRadialGradient(0, 0, 0, 0, 0, gx);
  sky.addColorStop(0, `rgba(46,98,255,${dark ? 0.32 : 0.2})`);
  sky.addColorStop(0.62, 'rgba(46,98,255,0)');
  ctx.fillStyle = sky;
  ctx.fillRect(-gx, -gx, gx * 2, gx * 2);
  ctx.restore();

  const planet = new Path2D();
  planet.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
  ctx.save();
  ctx.fillStyle = base;
  for (const [offset, blur, color] of [
    [-0.5, 2.2, 'rgba(46,98,255,0.6)'],
    [-2.4, 6, 'rgba(10,71,255,0.32)'],
  ]) {
    ctx.shadowColor = color;
    ctx.shadowBlur = blur * em * scale;
    ctx.shadowOffsetY = offset * em * scale;
    ctx.fill(planet);
  }
  ctx.restore();

  // Luce blu appena dentro il bordo.
  ctx.save();
  ctx.clip(planet);
  const ring = new Path2D();
  ring.rect(cx - rx * 2, cy - ry * 2, rx * 4, ry * 4);
  ring.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
  ctx.shadowColor = 'rgba(46,98,255,0.42)';
  ctx.shadowBlur = 2.2 * em * scale;
  ctx.shadowOffsetY = 0.7 * em * scale;
  ctx.fillStyle = '#000';
  ctx.fill(ring, 'evenodd');
  ctx.restore();

  ctx.save();
  ctx.strokeStyle = PULSE;
  ctx.lineWidth = 0.08 * em;
  ctx.beginPath();
  ctx.ellipse(cx, cy, rx, ry, 0, Math.PI, Math.PI * 2);
  ctx.stroke();
  ctx.restore();
}

/** Puntini fitti che sfumano verso i bordi (in alto a destra). */
function paintMatrix(ctx, W, oy, ref, em, dark) {
  const w = 0.72 * ref;
  const h = 0.625 * ref;
  const x0 = W + 0.06 * ref - w;
  const y0 = oy + 0.05 * ref;
  const step = 0.67 * em;
  const r = 0.07 * em;
  const cx = x0 + w / 2;
  const cy = y0 + h / 2;
  const rx = (w / 2) * Math.SQRT2;
  const ry = (h / 2) * Math.SQRT2;
  ctx.save();
  ctx.fillStyle = dark ? CARTA : NERO;
  for (let y = y0 + step / 2; y < y0 + h; y += step) {
    for (let x = x0 + step / 2; x < x0 + w; x += step) {
      const d = Math.hypot((x - cx) / rx, (y - cy) / ry);
      const mask = d <= 0.25 ? 1 : d >= 0.72 ? 0 : 1 - (d - 0.25) / 0.47;
      if (mask <= 0) continue;
      ctx.globalAlpha = 0.3 * mask * (dark ? 1 : 0.8);
      ctx.beginPath();
      ctx.arc(x, y, r, 0, Math.PI * 2);
      ctx.fill();
    }
  }
  ctx.restore();
}

// Fumo: le stesse curve del progetto (riquadro 400×500), due larghe e sfocate e due sottili.
const SMOKE = [
  ['M 250 520 C 228 430, 332 398, 292 318 S 200 210, 280 140 S 360 40, 300 -20', 0.2, 28, 8],
  ['M 312 520 C 330 446, 384 380, 344 300 S 298 222, 352 150', 0.14, 14, 8],
  ['M 270 520 C 250 440, 342 390, 302 310 S 214 204, 290 130 S 350 30, 320 -20', 0.55, 2, 1.4],
  ['M 232 520 C 200 452, 302 420, 262 340 S 180 250, 236 170 S 300 80, 252 -20', 0.34, 1.1, 1.4],
];

function paintSmoke(ctx, W, H, dark) {
  const sy = H / 500;
  const sx = Math.min(W / 400, sy);
  const ox = W - 400 * sx;
  const scale = currentScale(ctx);
  // Il tratto vero sta fuori dal foglio: sul foglio arriva solo la sua ombra sfocata (funziona ovunque).
  const far = W * 3;
  ctx.save();
  ctx.lineCap = 'round';
  for (const [d, alpha, width, blur] of SMOKE) {
    ctx.save();
    ctx.translate(ox + far, 0);
    ctx.scale(sx, sy);
    ctx.lineWidth = width;
    ctx.strokeStyle = '#000';
    ctx.shadowColor = dark ? rgba(CARTA, alpha) : rgba(NERO, alpha * 0.5);
    ctx.shadowBlur = 2 * blur * Math.min(sx, sy) * scale;
    ctx.shadowOffsetX = -far * scale;
    ctx.stroke(new Path2D(d));
    ctx.restore();
  }
  ctx.restore();
}

function paintRules(ctx, W, H, em, dark) {
  const w = hairline(em);
  ctx.save();
  ctx.fillStyle = dark ? rgba(CARTA, 0.09) : rgba(NERO, 0.09);
  for (const f of [0.08, 0.29, 0.5, 0.71, 0.92]) ctx.fillRect(W * f - w / 2, 0, w, H);
  ctx.restore();
}

/** Impulso: un tratto blu che scende lungo una linea e finisce in un punto luminoso. */
function paintPulse(ctx, W, H, em, fmt) {
  const x = W * 0.71;
  const y0 = Math.max(H * 0.16, fmt.safe ? fmt.safe.top + em : 0);
  const length = 5.4 * em;
  const w = hairline(em);
  const tip = y0 + length;
  ctx.save();
  const trail = ctx.createLinearGradient(0, y0, 0, tip);
  trail.addColorStop(0, 'rgba(46,98,255,0)');
  trail.addColorStop(1, BLUE_2);
  ctx.fillStyle = trail;
  ctx.fillRect(x - w / 2, y0, w, length);
  const glow = ctx.createRadialGradient(x, tip, 0, x, tip, 0.6 * em);
  glow.addColorStop(0, 'rgba(46,98,255,0.75)');
  glow.addColorStop(1, 'rgba(46,98,255,0)');
  ctx.fillStyle = glow;
  ctx.fillRect(x - 0.6 * em, tip - 0.6 * em, 1.2 * em, 1.2 * em);
  ctx.fillStyle = PULSE;
  ctx.beginPath();
  ctx.arc(x, tip, 0.085 * em, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}

function paintGlassGlow(ctx, W, H, ref, dark) {
  const k = dark ? 1 : 0.5;
  const blob = (cx, cy, r, stops) => {
    const glow = ctx.createRadialGradient(cx, cy, 0, cx, cy, r);
    stops.forEach(([offset, color]) => glow.addColorStop(offset, color));
    ctx.fillStyle = glow;
    ctx.fillRect(cx - r, cy - r, r * 2, r * 2);
  };
  ctx.save();
  blob(0.29 * ref, 0.43 * ref, 0.43 * ref * Math.SQRT2, [
    [0, `rgba(10,71,255,${0.72 * k})`],
    [0.4, `rgba(10,71,255,${0.22 * k})`],
    [0.68, 'rgba(10,71,255,0)'],
  ]);
  blob(W - 0.14 * ref, H - 0.295 * ref, 0.22 * ref * Math.SQRT2, [
    [0, `rgba(111,150,255,${0.34 * k})`],
    [0.66, 'rgba(111,150,255,0)'],
  ]);
  ctx.restore();
}

/**
 * Lastra di vetro inclinata in prospettiva, come perspective(40em) rotateY(-9deg) rotateX(4deg):
 * restituisce i quattro angoli e il riquadro interno (dove il testo resta dritto e leggibile).
 */
export function glassFrame(W, H, fmt, em) {
  let left = W * 0.11;
  let right = W * 0.89;
  let top = H * 0.16;
  let bottom = H * 0.84;
  if (fmt.safe) {
    top = Math.max(top, fmt.safe.top + H * 0.02);
    bottom = Math.min(bottom, H - fmt.safe.bottom - H * 0.02);
  }
  if (W > H * 1.3) {
    const width = H * 1.3;
    left = (W - width) / 2;
    right = left + width;
  }
  const cx = (left + right) / 2;
  const cy = (top + bottom) / 2;
  const hw = (right - left) / 2;
  const hh = (bottom - top) / 2;
  const depth = 40 * em;
  const ax = 4 * DEG;
  const ay = -9 * DEG;
  const project = (x, y) => {
    const y1 = y * Math.cos(ax);
    const z1 = y * Math.sin(ax);
    const x2 = x * Math.cos(ay) + z1 * Math.sin(ay);
    const z2 = -x * Math.sin(ay) + z1 * Math.cos(ay);
    const k = depth / (depth - z2);
    return { x: cx + x2 * k, y: cy + y1 * k };
  };
  const quad = [project(-hw, -hh), project(hw, -hh), project(hw, hh), project(-hw, hh)];
  const inner = {
    x: Math.max(quad[0].x, quad[3].x) + 1.6 * em,
    y: Math.max(quad[0].y, quad[1].y) + 1.7 * em,
    right: Math.min(quad[1].x, quad[2].x) - 1.6 * em,
    bottom: Math.min(quad[2].y, quad[3].y) - 1.7 * em,
  };
  return { quad, inner, radius: 1.1 * em };
}

function roundedQuad(points, radius, dx = 0) {
  const path = new Path2D();
  const pts = points.map((p) => ({ x: p.x + dx, y: p.y }));
  const last = pts[pts.length - 1];
  path.moveTo((last.x + pts[0].x) / 2, (last.y + pts[0].y) / 2);
  pts.forEach((point, i) => {
    const next = pts[(i + 1) % pts.length];
    path.arcTo(point.x, point.y, next.x, next.y, radius);
  });
  path.closePath();
  return path;
}

function paintGlassPane(ctx, frame, W, H, em, dark) {
  const { quad, radius } = frame;
  const pane = roundedQuad(quad, radius);
  const scale = currentScale(ctx);
  ctx.save();
  // Ombra portata, solo fuori dalla lastra.
  const outside = new Path2D();
  outside.rect(-W, -H, W * 3, H * 3);
  outside.addPath(pane);
  ctx.save();
  ctx.clip(outside, 'evenodd');
  const far = W * 3;
  ctx.shadowColor = dark ? 'rgba(0,0,0,0.6)' : 'rgba(40,32,20,0.18)';
  ctx.shadowBlur = 3 * em * scale;
  ctx.shadowOffsetX = -far * scale;
  ctx.shadowOffsetY = 1.6 * em * scale;
  ctx.fillStyle = '#000';
  ctx.fill(roundedQuad(quad, radius, far));
  ctx.restore();

  ctx.fillStyle = dark ? rgba(CARTA, 0.06) : 'rgba(255,255,255,0.5)';
  ctx.fill(pane);
  // Riflesso: più chiaro in alto a sinistra.
  ctx.save();
  ctx.clip(pane);
  const sheen = ctx.createLinearGradient(quad[0].x, quad[0].y, quad[2].x, quad[2].y);
  sheen.addColorStop(0, 'rgba(255,255,255,0.07)');
  sheen.addColorStop(0.45, 'rgba(255,255,255,0.015)');
  sheen.addColorStop(1, 'rgba(255,255,255,0)');
  ctx.fillStyle = sheen;
  ctx.fill(pane);
  ctx.restore();
  // Filo di luce sul bordo alto e bordo sottile.
  ctx.strokeStyle = 'rgba(255,255,255,0.14)';
  ctx.lineWidth = hairline(em);
  ctx.beginPath();
  const inset = hairline(em) * 1.5;
  ctx.moveTo(quad[0].x + radius, quad[0].y + inset + (quad[1].y - quad[0].y) * (radius / (quad[1].x - quad[0].x)));
  ctx.lineTo(quad[1].x - radius, quad[1].y + inset - (quad[1].y - quad[0].y) * (radius / (quad[1].x - quad[0].x)));
  ctx.stroke();
  ctx.strokeStyle = dark ? rgba(CARTA, 0.18) : rgba(NERO, 0.12);
  ctx.stroke(pane);
  ctx.restore();
}

/* ---------- Testo: riquadro, parola fantasma, riquadro blu, punto blu ---------- */

/** Riquadro del testo per gli stili che occupano spazio fisso (etichetta in alto, vetro, richiami, contatore). */
export function adjustNightBox(box, t, parts, em, sheet, fmt) {
  const LS = LABEL * em;
  let next = { ...box };
  if (t.author === 'label' && t.labelTop && parts) {
    const shift = LS * 1.2 + t.labelGap * em;
    next.y += shift;
    next.h -= shift;
  }
  if (t.author === 'callouts' && parts) {
    next.y += 3.2 * em;
    next.h -= 6.4 * em;
  }
  if (t.author === 'glass') {
    const { inner } = glassFrame(sheet.w, sheet.h, fmt, em);
    let top = inner.y;
    let bottom = inner.bottom;
    if (parts?.work) top += LS * 1.2 + 1.2 * em;
    if (parts?.author) bottom -= 0.85 * em * 1.2 + 1.2 * em;
    next = { x: inner.x, y: top, w: inner.right - inner.x, h: bottom - top };
  }
  if (t.decor.includes('counter')) {
    const limit = counterLine(sheet.h, fmt, em) - 1.4 * em;
    if (next.y + next.h > limit) next.h = Math.max(4 * em, limit - next.y);
  }
  return next;
}

/** Spazio sotto al testo per l'autore (stili a etichetta). */
export function nightAuthorHeight(t, parts, em) {
  if (t.author === 'label') {
    if (t.labelTop) return 0;
    let height = t.labelGap * em + LABEL * em * 1.2;
    if (t.labelWork === 'below' && parts.author && parts.work) height += 0.6 * em + 0.75 * em * 1.2;
    return height;
  }
  if (t.author === 'bodoni') return t.labelGap * em + 0.85 * em * 1.2;
  return 0;
}

/** Parola fantasma: la parola segnata, enorme e solo a contorno, in basso a sinistra. */
export function drawGhostWord(ctx, word, { W, H, em, dark, fmt }) {
  const { lead, trail } = punctuationSpan(word);
  const core = word.slice(lead, word.length - trail).toUpperCase();
  if (!core) return;
  let size = 8.6 * em;
  ctx.save();
  ctx.font = fontString(FONTS.montserrat, size, { weight: 800 });
  setSpacing(ctx, -0.05 * size);
  const width = ctx.measureText(core).width;
  const maxWidth = W * 1.12;
  if (width > maxWidth) {
    size *= maxWidth / width;
    ctx.font = fontString(FONTS.montserrat, size, { weight: 800 });
    setSpacing(ctx, -0.05 * size);
  }
  const bottom = fmt.safe ? H - fmt.safe.bottom * 0.55 : H;
  ctx.globalCompositeOperation = 'source-over';
  ctx.lineJoin = 'round';
  ctx.lineWidth = 0.011 * size;
  ctx.strokeStyle = dark ? rgba(CARTA, 0.22) : rgba(NERO, 0.16);
  ctx.strokeText(core, -0.06 * size, bottom + 0.0785 * size);
  ctx.restore();
}

// Segno "b": 'box' riquadro inclinato con Bodoni, 'blue' Bodoni blu senza riquadro, 'dot' riquadro dritto con
// il carattere a puntini, 'pixel' come 'dot' ma allo stesso corpo del testo (per le frasi già a puntini).
const BOX_SCALE = { box: 1.2, blue: 1.18, dot: 1.16, pixel: 1 };
const BOX_ROOM = { box: 0.28, blue: 0.04, dot: 0.58, pixel: 0.6 };

const isDotted = (style) => style === 'dot' || style === 'pixel';

/** Carattere della parola nel riquadro, già ingrandito rispetto al testo. */
export function boxFont(style, size) {
  const big = size * (BOX_SCALE[style] ?? BOX_SCALE.box);
  return isDotted(style) ? fontString(FONTS.doto, big, { weight: 900 }) : fontString(FONTS.bodoni, big, { italic: true, weight: 500 });
}

/** Parti di una parola con il riquadro blu: punteggiatura prima, parola, punteggiatura dopo. */
function boxParts(text) {
  const { lead, trail } = punctuationSpan(text);
  return { before: text.slice(0, lead), core: text.slice(lead, text.length - trail), after: text.slice(text.length - trail) };
}

/** Larghezza di una parola con il riquadro blu (a corpo REF: measureBig misura il carattere già ingrandito). */
export function boxWordWidth(text, measure, measureBig, style, ref) {
  const { before, core, after } = boxParts(text);
  return measure(before) + measureBig(core) + (BOX_ROOM[style] ?? BOX_ROOM.box) * ref + measure(after);
}

const DOT_END = /^(.*?)\.([»”"’]*)$/u;

/** Disegna il testo; se richiesto il punto finale è blu. */
export function fillInk(ctx, text, x, y, blueDot, dotColor = BLUE_2) {
  const match = blueDot ? DOT_END.exec(text) : null;
  if (!match) {
    ctx.fillText(text, x, y);
    return;
  }
  const [, head, tail] = match;
  ctx.fillText(head, x, y);
  const dotX = x + ctx.measureText(head).width;
  ctx.save();
  ctx.globalCompositeOperation = 'source-over';
  ctx.fillStyle = dotColor;
  ctx.fillText('.', dotX, y);
  ctx.restore();
  if (tail) ctx.fillText(tail, dotX + ctx.measureText('.').width, y);
}

/**
 * Parola con il riquadro blu inclinato (Bodoni corsivo bianco), dritto (a puntini) o, con lo stile 'blue',
 * in Bodoni blu. `invert`: riquadro bianco e scritta blu, per i testi già su fondo blu.
 * Il contesto è già traslato all'inizio della parola, sulla linea di base.
 */
export function drawBoxWord(ctx, text, size, { style, mainFont, spacing, blueDot, dotColor, invert = false }) {
  const { before, core, after } = boxParts(text);
  ctx.save();
  ctx.font = mainFont;
  setSpacing(ctx, spacing);
  ctx.fillText(before, 0, 0);
  let x = before ? ctx.measureText(before).width : 0;
  ctx.font = boxFont(style, size);
  setSpacing(ctx, 0);
  const coreWidth = ctx.measureText(core).width;
  ctx.globalCompositeOperation = 'source-over';
  if (style === 'blue') {
    ctx.fillStyle = BLUE;
    ctx.fillText(core, x, 0);
    x += coreWidth + BOX_ROOM.blue * size;
  } else if (isDotted(style)) {
    // Come la parola evidenziata sul sito: margine .05em, bordo .2em, da .03em sotto la cima a .08em sotto il fondo.
    const k = BOX_SCALE[style];
    const margin = style === 'pixel' ? 0.1 * size : 0.05 * k * size;
    const pad = 0.2 * k * size;
    ctx.fillStyle = invert ? '#FFFFFF' : BLUE;
    if (style === 'pixel') ctx.fillRect(x + margin, -0.9 * size, coreWidth + pad * 2, 1.2 * size);
    else ctx.fillRect(x + margin, -0.82 * k * size, coreWidth + pad * 2, 1.05 * k * size);
    ctx.fillStyle = invert ? BLUE : '#FFFFFF';
    ctx.fillText(core, x + margin + pad, 0);
    x += coreWidth + (margin + pad) * 2;
  } else {
    const left = x - 0.06 * size;
    const right = x + coreWidth + 0.34 * size;
    const top = -0.9 * size;
    const bottom = 0.18 * size;
    const lean = Math.tan(10 * DEG) * ((bottom - top) / 2);
    ctx.fillStyle = BLUE;
    ctx.fill(roundedQuad([
      { x: left + lean, y: top },
      { x: right + lean, y: top },
      { x: right - lean, y: bottom },
      { x: left - lean, y: bottom },
    ], 0.12 * size));
    ctx.fillStyle = '#FFFFFF';
    ctx.fillText(core, x + 0.14 * size, 0);
    x += coreWidth + BOX_ROOM.box * size;
  }
  ctx.restore();
  if (after) {
    ctx.save();
    ctx.font = mainFont;
    setSpacing(ctx, spacing);
    fillInk(ctx, after, x, 0, blueDot, dotColor);
    ctx.restore();
  }
}

/* ---------- Autore ---------- */

function labelLine(ctx, text, { x, top, size, spacing = 0.2, color, align = 'left', maxWidth = Infinity, dot = false }) {
  if (!text) return;
  const label = text.toUpperCase();
  let fs = size;
  const measureAt = (value) => {
    ctx.font = fontString(FONTS.montserrat, value, { weight: 600 });
    return spacedWidth(ctx, label, value * spacing) + (dot ? value * 1.5 : 0);
  };
  let width = measureAt(fs);
  if (width > maxWidth) {
    fs *= maxWidth / width;
    width = measureAt(fs);
  }
  const start = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;
  const baseline = baselineIn(ctx, top, size * 1.2);
  if (dot) {
    const r = fs * 0.3;
    const cy = top + size * 0.6;
    ctx.fillStyle = 'rgba(46,98,255,0.18)';
    ctx.beginPath();
    ctx.arc(start + r, cy, r + fs * 0.45, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = BLUE_2;
    ctx.beginPath();
    ctx.arc(start + r, cy, r, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.fillStyle = color;
  fillSpaced(ctx, label, start + (dot ? fs * 1.5 : 0), baseline, fs * spacing, 'left');
}

function bodoniLine(ctx, text, { x, top, size, color, align = 'left', maxWidth = Infinity, dot = false }) {
  if (!text) return;
  let fs = size;
  const gap = dot ? fs * 0.36 + fs * 0.6 : 0;
  ctx.font = fontString(FONTS.bodoni, fs, { italic: true, weight: 400 });
  let width = ctx.measureText(text).width + gap;
  if (width > maxWidth) {
    fs *= maxWidth / width;
    ctx.font = fontString(FONTS.bodoni, fs, { italic: true, weight: 400 });
    width = ctx.measureText(text).width + gap * (fs / size);
  }
  const start = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;
  const baseline = baselineIn(ctx, top, size * 1.2);
  if (dot) {
    ctx.fillStyle = BLUE_2;
    ctx.beginPath();
    ctx.arc(start + fs * 0.18, top + size * 0.62, fs * 0.18, 0, Math.PI * 2);
    ctx.fill();
  }
  ctx.fillStyle = color;
  ctx.fillText(text, start + gap * (fs / size), baseline);
}

export function drawNightAuthor(ctx, s, parts, { block, box, sheet, em, align, fmt, lang }) {
  const t = s.template;
  const tn = tone(s.dark);
  const LS = LABEL * em;
  const anchor = align === 'center' ? 'center' : align === 'right' ? 'right' : 'left';
  const ax = anchor === 'center' ? box.x + box.w / 2 : anchor === 'right' ? block.right : block.left;
  // L'etichetta può uscire dal riquadro del testo (fino al margine del foglio), il testo no.
  const margin = 2 * em;
  const maxWidth = anchor === 'center' ? box.w : anchor === 'right' ? Math.max(box.w, ax - margin) : Math.max(box.w, sheet.w - margin - ax);
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  ctx.textBaseline = 'alphabetic';
  ctx.textAlign = 'left';
  switch (t.author) {
    case 'label': {
      const color = s.dark && t.labelColor ? t.labelColor : tn.muted;
      const below = t.labelWork === 'below' && parts.author && parts.work;
      const text = below ? parts.author : [parts.author, parts.work].filter(Boolean).join(' · ');
      const top = t.labelTop ? box.y - (LS * 1.2 + t.labelGap * em) : block.bottom + t.labelGap * em;
      labelLine(ctx, text, { x: ax, top, size: LS, color, align: anchor, maxWidth, dot: t.labelDot });
      if (below) bodoniLine(ctx, parts.work, { x: ax, top: top + LS * 1.2 + 0.6 * em, size: 0.75 * em, color: tn.soft, align: anchor, maxWidth });
      break;
    }
    case 'bodoni': {
      const text = [parts.author, parts.work].filter(Boolean).join(', ');
      bodoniLine(ctx, text, { x: ax, top: block.bottom + t.labelGap * em, size: 0.85 * em, color: tn.soft, align: anchor, maxWidth, dot: true });
      break;
    }
    case 'glass': {
      const { inner } = glassFrame(sheet.w, sheet.h, fmt, em);
      const width = inner.right - inner.x;
      if (parts.work) labelLine(ctx, parts.work, { x: inner.x, top: inner.y, size: LS, color: tn.soft, maxWidth: width });
      if (parts.author) bodoniLine(ctx, parts.author, { x: inner.x, top: inner.bottom - 0.85 * em * 1.2, size: 0.85 * em, color: tn.soft, maxWidth: width });
      break;
    }
    case 'callouts':
      drawCallouts(ctx, s, parts, { block, sheet, em, fmt, lang });
      break;
    default:
      break;
  }
  ctx.restore();
}

/** Richiami come sul sito: punto blu con alone, filo sottile, etichetta in fondo al filo. */
function drawCallouts(ctx, s, parts, { block, sheet, em, fmt, lang }) {
  const tn = tone(s.dark);
  const W = sheet.w;
  const H = sheet.h;
  const LS = LABEL * em;
  const minY = (fmt.safe ? fmt.safe.top : 0) + 1.8 * em;
  const maxY = H - (fmt.safe ? fmt.safe.bottom : 0) - 1.2 * em;
  const items = [];
  if (parts.author) items.push({ prefix: lang === 'en' ? 'Author' : 'Autore', value: parts.author, x: W * 0.58, y: block.top - 2.4 * em, dir: 1, length: 7.4 * em });
  if (parts.work) items.push({ prefix: lang === 'en' ? 'Work' : 'Opera', value: parts.work, x: W * 0.42, y: block.bottom + 2.4 * em, dir: -1, length: 7.6 * em });
  const line = hairline(em);
  for (const item of items) {
    const y = Math.min(maxY, Math.max(minY, item.y));
    const prefix = `${item.prefix} · `.toUpperCase();
    const value = item.value.toUpperCase();
    let fs = LS;
    const widthAt = (size) => {
      ctx.font = fontString(FONTS.montserrat, size, { weight: 600 });
      return spacedWidth(ctx, prefix, size * 0.18) + size * 0.18 + spacedWidth(ctx, value, size * 0.18);
    };
    let textWidth = widthAt(fs);
    // Etichetta lunga: prima il punto si sposta verso il centro, poi (se serve ancora) il testo rimpicciolisce.
    const wanted = Math.max(item.length, textWidth);
    if (item.dir > 0) item.x = Math.min(item.x, Math.max(W * 0.08, W * 0.94 - wanted));
    else item.x = Math.max(item.x, Math.min(W * 0.92, W * 0.06 + wanted));
    const room = item.dir > 0 ? W * 0.94 - item.x : item.x - W * 0.06;
    if (textWidth > room) {
      fs *= room / textWidth;
      textWidth = widthAt(fs);
    }
    const length = Math.min(room, Math.max(item.length, textWidth));
    const end = item.x + item.dir * length;
    ctx.fillStyle = tn.line(0.55);
    ctx.fillRect(Math.min(item.x, end), y - line / 2, length, line);
    ctx.fillStyle = 'rgba(46,98,255,0.18)';
    ctx.beginPath();
    ctx.arc(item.x, y, 0.44 * em, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = BLUE_2;
    ctx.beginPath();
    ctx.arc(item.x, y, 0.2 * em, 0, Math.PI * 2);
    ctx.fill();
    const top = y - 0.45 * fs - fs * 1.2;
    const baseline = baselineIn(ctx, top, fs * 1.2);
    const start = item.dir > 0 ? end - textWidth : end;
    ctx.fillStyle = tn.muted;
    const prefixWidth = fillSpaced(ctx, prefix, start, baseline, fs * 0.18, 'left');
    ctx.fillStyle = tn.fg;
    fillSpaced(ctx, value, start + prefixWidth + fs * 0.18, baseline, fs * 0.18, 'left');
  }
}

/* ---------- Dettagli: numero grande, etichetta di pagina, contatore ---------- */

/** Riga in basso (firma, numero di pagina, freccia): sopra al contatore, se il template ne ha uno. */
export function bottomRowTop(H, fmt, em, counter) {
  const top = H - (fmt.safe ? fmt.safe.bottom + 0.6 * em : 1.6 * em) - LABEL * em * 1.2;
  return counter ? top - 3.2 * em : top;
}

/** Il testo non scende fino alla riga in basso, quando c'è. */
export function clearBottomRow(box, sheet, fmt, em, counter) {
  const limit = bottomRowTop(sheet.h, fmt, em, counter) - 1.2 * em;
  return box.y + box.h > limit ? { ...box, h: Math.max(4 * em, limit - box.y) } : box;
}

function counterLine(H, fmt, em) {
  const bottom = H - (fmt.safe ? fmt.safe.bottom : 0) - 1.8 * em;
  return bottom - LABEL * em * 1.2 - 0.9 * em;
}

export function drawNightDetails(ctx, s, { sheet, fmt, pageIndex, total, em }) {
  const t = s.template;
  const decor = t.decor;
  if (!decor.some((id) => id === 'bignumber' || id === 'pagelabel' || id === 'counter')) return;
  const tn = tone(s.dark);
  const W = sheet.w;
  const H = sheet.h;
  const LS = LABEL * em;
  const two = (n) => String(n).padStart(2, '0');
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  ctx.textBaseline = 'alphabetic';
  ctx.textAlign = 'left';

  if (decor.includes('bignumber')) {
    const size = 9.5 * em;
    ctx.font = fontString(FONTS.bodoni, size, { italic: true, weight: 400 });
    setSpacing(ctx, -0.02 * size);
    const top = (fmt.safe ? fmt.safe.top * 0.6 : 0) - 0.95 * em;
    ctx.textAlign = 'right';
    ctx.lineJoin = 'round';
    ctx.lineWidth = 0.008 * size;
    ctx.strokeStyle = tn.line(0.32);
    ctx.strokeText(two(pageIndex + 1), W - 4.75 * em, baselineIn(ctx, top, size));
    ctx.textAlign = 'left';
    setSpacing(ctx, 0);
  }

  if (decor.includes('pagelabel')) {
    const top = fmt.safe ? fmt.safe.top + 0.8 * em : 2.2 * em;
    labelLine(ctx, `(${two(pageIndex + 1)})`, { x: W * 0.08 + 0.9 * em, top, size: LS, color: tn.muted });
  }

  if (decor.includes('counter')) {
    const left = 2 * em;
    const right = W - 2 * em;
    const lineY = counterLine(H, fmt, em);
    const rowTop = lineY + 0.9 * em;
    ctx.fillStyle = tn.line(0.12);
    ctx.fillRect(left, lineY, right - left, hairline(em));
    ctx.font = fontString(FONTS.montserrat, LS, { weight: 600 });
    const spacing = LS * 0.16;
    const baseline = baselineIn(ctx, rowTop, LS * 1.2);
    ctx.fillStyle = tn.fg;
    const first = fillSpaced(ctx, two(pageIndex + 1), left, baseline, spacing, 'left');
    ctx.fillStyle = tn.muted;
    fillSpaced(ctx, ` / ${two(total)}`, left + first + spacing, baseline, spacing, 'left');
    const count = Math.max(1, Math.min(total, 10));
    const tickW = 1.2 * em;
    const tickH = 0.12 * em;
    const gap = 0.25 * em;
    let x = right - (count * tickW + (count - 1) * gap);
    const y = rowTop + LS * 0.6 - tickH / 2;
    for (let i = 0; i < count; i += 1) {
      ctx.fillStyle = i === pageIndex ? BLUE_2 : tn.line(0.25);
      ctx.fillRect(x, y, tickW, tickH);
      x += tickW + gap;
    }
  }
  ctx.restore();
}

/** Firma, numero di pagina e testatina dei template Notte e Studio: etichette in Montserrat. */
export function nightLabel(ctx, s, text, { x, top, em, align = 'left', spacing = 0.2, upper = true, maxWidth = Infinity }) {
  const tn = tone(s.dark);
  ctx.save();
  setSpacing(ctx, 0);
  ctx.globalCompositeOperation = 'source-over';
  ctx.textAlign = 'left';
  const size = LABEL * em;
  if (upper) labelLine(ctx, text, { x, top, size, spacing, color: tn.muted, align, maxWidth });
  else {
    ctx.font = fontString(FONTS.montserrat, size * 1.1, { weight: 600 });
    const width = spacedWidth(ctx, text, size * 0.04);
    const start = align === 'center' ? x - width / 2 : align === 'right' ? x - width : x;
    ctx.fillStyle = tn.muted;
    fillSpaced(ctx, text, start, baselineIn(ctx, top, size * 1.2), size * 0.04, 'left');
  }
  ctx.restore();
}
