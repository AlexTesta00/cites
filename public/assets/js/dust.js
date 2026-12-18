// Polvere che sale lentamente, come sul sito di Alex: granelli generati con lo stesso
// generatore (Park e Miller), i più vicini sono più grandi, più tenui e salgono prima.

export function sprinkle(host, { seed = 7, count = 80, y0 = 0, y1 = 100 } = {}) {
  let state = seed;
  const random = () => {
    state = (state * 16807) % 2147483647;
    return (state - 1) / 2147483646;
  };
  const specks = document.createDocumentFragment();
  for (let i = 0; i < count; i += 1) {
    const z = random();
    const duration = 14 + (1 - z) * 26;
    const x = random() * 100;
    const y = y0 + random() * (y1 - y0);
    const size = 2 * (0.4 + z * z * 1.9);
    const alpha = Math.min(0.75, (0.1 + random() * 0.42) * (1 - 0.5 * z) * 1.25);
    const delay = -random() * duration;
    const sway = 7 + random() * 4;
    const swayDelay = -random() * 8;
    const speck = document.createElement('span');
    speck.className = 'speck';
    speck.style.cssText = `--x:${x.toFixed(2)}%;--y:${y.toFixed(2)}%;--r:${size.toFixed(2)}px;--a:${alpha.toFixed(2)};--d:${duration.toFixed(1)}s;--t:${delay.toFixed(1)}s;--o:${sway.toFixed(1)}s;--t2:${swayDelay.toFixed(1)}s`;
    specks.append(speck);
  }
  host.replaceChildren(specks);
}

/** Riempie i contenitori [data-dust] (data-seed, data-count, data-y0, data-y1); meno granelli sui telefoni. */
export function sprinkleAll(root = document) {
  const small = window.matchMedia('(max-width: 640px)').matches;
  root.querySelectorAll('[data-dust]').forEach((host) => {
    const count = Number(host.dataset.count) || 80;
    sprinkle(host, {
      seed: Number(host.dataset.seed) || 7,
      count: Math.round(count * (small ? 0.55 : 1)),
      y0: Number(host.dataset.y0) || 0,
      y1: Number(host.dataset.y1) || 100,
    });
  });
}
