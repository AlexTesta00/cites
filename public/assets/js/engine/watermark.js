// Firma "cites" e filigrana delle immagini fatte con l'account gratuito.
//
// La filigrana sono righe sottili come quelle delle banconote, che si ingrossano dentro la parola "cites" ripetuta in
// diagonale. Passano sopra le lettere e lì si invertono (exclusion), quindi per toglierle bisogna ridisegnare anche il
// testo. Posizione, curve e inclinazione cambiano a ogni immagine: non c'è una maschera fissa da sottrarre.
// Sulle carte a metà tra chiaro e scuro l'inversione non si vede: lì le righe diventano un rilievo, ombra e luce.

import { FONTS, fontString } from './fonts.js';
import { between, seeded } from './random.js';

const WORD = 'cites';
const STRENGTH = 0.17;
const GAP = 9.5; // distanza tra le righe
const THIN = 0.6;
const THICK = 3.3;

function layerCanvas(width, height, scale) {
  const canvas = document.createElement('canvas');
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext('2d');
  ctx.setTransform(scale, 0, 0, scale, 0, 0);
  return { canvas, ctx };
}

/** Le righe ondulate, da un bordo all'altro. */
function wavePath(W, H, rand) {
  const path = new Path2D();
  const phase = [between(rand, 0, 6.28), between(rand, 0, 6.28)];
  const slow = between(rand, 0.0062, 0.0082);
  const fast = between(rand, 0.017, 0.023);
  for (let row = -60; row < H + 60; row += GAP) {
    const y = row + between(rand, 0, 1.6);
    for (let x = -8; x <= W + 8; x += 8) {
      const at = y + 22 * Math.sin(slow * x + phase[0] + row * 0.004) + 6 * Math.sin(fast * x + phase[1] - row * 0.011);
      if (x < 0) path.moveTo(x, at);
      else path.lineTo(x, at);
    }
  }
  return path;
}

/** La parola ripetuta in diagonale; ogni volta un po' spostata, inclinata e ingrandita a caso. */
function drawWords(ctx, W, H, rand) {
  const stepX = 640;
  const stepY = 300;
  const reach = Math.hypot(W, H) / 2;
  ctx.translate(W / 2, H / 2);
  ctx.rotate(-0.42);
  ctx.translate(between(rand, -0.5, 0.5) * stepX, between(rand, -0.5, 0.5) * stepY);
  ctx.font = fontString(FONTS.montserrat, 190, { weight: 800 });
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  for (let y = -reach - stepY, row = 0; y < reach + stepY; y += stepY, row += 1) {
    for (let x = -reach - stepX; x < reach + stepX; x += stepX) {
      ctx.save();
      ctx.translate(x + (row % 2) * stepX * 0.5 + between(rand, -17, 17), y + between(rand, -11, 11));
      ctx.rotate(between(rand, -0.08, 0.08));
      ctx.scale(between(rand, 0.94, 1.08), between(rand, 0.94, 1.08));
      ctx.fillText(WORD, 0, 0);
      ctx.restore();
    }
  }
}

function buildLayer(W, H, width, height, scale, stamp) {
  const rand = seeded(stamp, 'filigrana');
  const words = layerCanvas(width, height, scale);
  drawWords(words.ctx, W, H, rand);
  const waves = wavePath(W, H, rand);
  const { canvas, ctx } = layerCanvas(width, height, scale);
  const grey = Math.round(255 * STRENGTH);
  ctx.strokeStyle = `rgb(${grey},${grey},${grey})`;
  // Righe grosse, tenute solo dentro le parole; poi le stesse righe, sottili, su tutta la pagina.
  ctx.lineWidth = THICK;
  ctx.stroke(waves);
  ctx.save();
  ctx.setTransform(1, 0, 0, 1, 0, 0);
  ctx.globalCompositeOperation = 'destination-in';
  ctx.drawImage(words.canvas, 0, 0);
  ctx.restore();
  ctx.lineWidth = THIN;
  ctx.stroke(waves);
  return canvas;
}

// Quanto l'immagine è a mezza tinta, da 0 a 1. Dipende da carta e luce, non dalla frase: si misura una volta per template.
const reliefs = new Map();

function reliefOf(canvas, look) {
  if (!reliefs.has(look)) {
    const side = 12;
    const probe = document.createElement('canvas');
    probe.width = side;
    probe.height = side;
    const ctx = probe.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(canvas, 0, 0, side, side);
    const { data } = ctx.getImageData(0, 0, side, side);
    let sum = 0;
    for (let i = 0; i < data.length; i += 4) {
      const tone = (0.3 * data[i] + 0.59 * data[i + 1] + 0.11 * data[i + 2]) / 255;
      sum += Math.max(0, 1 - Math.abs(2 * tone - 1) * 1.6);
    }
    reliefs.set(look, sum / (side * side));
  }
  return reliefs.get(look);
}

// L'anteprima si ridisegna a ogni tasto: la sua filigrana si prepara una volta sola.
let lastKey = '';
let lastLayer = null;

/**
 * @param {string} look template, carta e formato: da questi dipende quanto rilievo serve
 * @param {number} stamp cambia il disegno: nell'anteprima è sempre lo stesso, in ogni immagine scaricata è nuovo
 * @param {boolean} keep tiene il disegno da parte per la prossima volta
 */
export function drawWatermark(ctx, { W, H, scale, look, stamp, keep }) {
  const { width, height } = ctx.canvas;
  const key = [width, height, scale, stamp].join('|');
  const layer = key === lastKey ? lastLayer : buildLayer(W, H, width, height, scale, stamp);
  if (keep) [lastKey, lastLayer] = [key, layer];
  const relief = reliefOf(ctx.canvas, look);
  ctx.save();
  ctx.setTransform(1, 0, 0, 1, 0, 0);
  ctx.globalAlpha = 1;
  ctx.globalCompositeOperation = 'exclusion';
  ctx.drawImage(layer, 0, 0);
  if (relief > 0.12) {
    ctx.globalAlpha = 0.3 * relief;
    ctx.globalCompositeOperation = 'multiply';
    ctx.drawImage(layer, 0, 0);
    ctx.globalAlpha = relief;
    ctx.globalCompositeOperation = 'screen';
    ctx.drawImage(layer, 0, Math.round(THICK * scale));
  }
  ctx.restore();
}

/**
 * "cites" con il punto blu, in basso a destra. Se l'angolo è già occupato (firma di chi scrive, freccia) sale in
 * verticale lungo il bordo.
 */
export function drawSignature(ctx, { unit, right, bottom, dark, upright }) {
  const size = 31 * unit;
  ctx.save();
  ctx.globalAlpha = 1;
  ctx.globalCompositeOperation = 'source-over';
  ctx.font = fontString(FONTS.montserrat, size, { weight: 700 });
  ctx.textAlign = 'left';
  ctx.textBaseline = 'alphabetic';
  const width = ctx.measureText(WORD).width;
  if (upright) {
    ctx.translate(right - 26 * unit, bottom - 8 * unit);
    ctx.rotate(-Math.PI / 2);
  } else {
    ctx.translate(right - 66 * unit - width, bottom);
  }
  ctx.fillStyle = dark ? 'rgba(255,255,255,0.85)' : 'rgba(20,20,24,0.78)';
  ctx.fillText(WORD, 0, 0);
  ctx.fillStyle = '#2E62FF';
  ctx.beginPath();
  ctx.arc(width + 8 * unit, -4.5 * unit, 4.8 * unit, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();
}
