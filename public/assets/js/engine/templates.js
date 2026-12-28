// Catalogo dei template. Ogni template è un insieme di scelte (superficie, carta, carattere,
// impaginazione, segni, dettagli) che l'utente può poi cambiare in "Personalizza".

export const FAMILIES = [
  { id: 'puntini', name: { it: 'Carta e puntini', en: 'Paper & dots' }, isNew: true },
  { id: 'notte', name: { it: 'Notte', en: 'Night' } },
  { id: 'studio', name: { it: 'Studio', en: 'Studio' } },
  { id: 'book', name: { it: 'Pagine di libro', en: 'Book pages' } },
  { id: 'special', name: { it: 'Carte speciali', en: 'Special papers' } },
  { id: 'notebook', name: { it: 'Quaderni', en: 'Notebooks' } },
  { id: 'archive', name: { it: 'Archivio', en: 'Archive' } },
  { id: 'desk', name: { it: 'Scrivania', en: 'On the desk' } },
  { id: 'minimal', name: { it: 'Minimal', en: 'Minimal' } },
];

const DEFAULTS = {
  surface: 'page',
  paper: 'gray',
  desk: null,
  shape: null,
  rotate: 0,
  light: 'soft',
  ruling: null,
  margin: false,
  font: 'garamond',
  italic: false,
  weight: null,
  upper: false,
  ink: 'black',
  align: 'center',
  valign: 'center',
  layout: 'block',
  size: 1,
  lineHeight: null,
  marks: 'none',
  hl: 'lime',
  pen: 'red',
  author: 'dash',
  pageNumber: false,
  runningHead: false,
  gutter: true,
  ghost: null,
  decor: [],
  sample: 0,
  // Template Carta e puntini (vedi dots.js)
  scene: null, // composizione dello sfondo e posto del testo
  over: null, // il testo sta su una lastra nera ('plate') o su una nuvoletta blu ('accent') invece che sulla carta
  // Template Notte e Studio (misure in em = 1/24 del lato di riferimento, vedi night.js)
  box: null, // riquadro del testo [x, y, larghezza, altezza] in frazioni del foglio
  em: null, // corpo massimo del testo in em
  tracking: 0, // spaziatura tra le lettere in em (solo con il carattere del template)
  dot: false, // punto finale blu
  boxStyle: 'box', // segno "b": 'box' riquadro blu inclinato, 'blue' parola blu senza riquadro, 'dot' e 'pixel' riquadro dritto a puntini
  labelDot: false, // pallino blu davanti all'etichetta dell'autore
  labelWork: 'inline', // opera nell'etichetta ('inline') o sotto, in Bodoni corsivo ('below')
  labelColor: null,
  labelTop: false, // etichetta sopra la citazione
  labelGap: 1.1, // distanza tra citazione ed etichetta, in em
  haze: null, // alone di luce sullo sfondo { x, y, color, stop }
  dust: 0, // granelli di polvere (su un 4:5; si scala con l'area)
  dustTop: 1, // frazione dell'altezza in cui cade la polvere
};

// Base comune dei template Carta e puntini: marmo chiaro, Geist fitto, punto finale blu, contatore nei caroselli.
const DOTS = { paper: 'marmo', ink: 'black', light: 'none', gutter: false, ghost: 0, hl: 'blue', pen: 'electric', font: 'geist', weight: 400, tracking: -0.045, align: 'left', valign: 'bottom', lineHeight: 1.02, dot: true, boxStyle: 'dot', pageNumber: 'many' };

const T = (id, family, name, options) => ({ ...DEFAULTS, ...options, id, family, name, decor: options.decor ?? [] });

// Base comune dei template nello stile di alextesta.space: carta nera, niente luce fotografica né piega.
const NIGHT = { paper: 'notte', ink: 'white', light: 'none', gutter: false, ghost: 0, hl: 'electric', pen: 'electric' };

export const TEMPLATES = [
  // Carta e puntini
  T('porcellana', 'puntini', { it: 'Porcellana', en: 'Porcelain' }, { ...DOTS, scene: 'porcellana', em: 2.75, author: 'tag', sample: 0 }),
  T('parola', 'puntini', { it: 'Parola chiave', en: 'Key word' }, { ...DOTS, scene: 'parola', weight: 300, tracking: -0.03, valign: 'center', em: 2.5, lineHeight: 1.26, dot: false, marks: 'key-b', author: 'proof', sample: 4 }),
  T('puntini', 'puntini', { it: 'Puntini', en: 'Dots' }, { ...DOTS, scene: 'puntini', font: 'doto', weight: 900, tracking: 0, valign: 'center', em: 4, lineHeight: 1.2, boxStyle: 'pixel', author: 'foot', sample: 2 }),
  T('passo', 'puntini', { it: 'Passo', en: 'Step' }, { ...DOTS, scene: 'passo', em: 2.45, author: 'tag', sample: 14 }),
  T('figura', 'puntini', { it: 'Figura', en: 'Plate' }, { ...DOTS, scene: 'figura', over: 'plate', ink: 'white', hl: 'electric', valign: 'top', em: 2.35, author: 'caption', sample: 1 }),
  T('messaggio', 'puntini', { it: 'Messaggio', en: 'Message' }, { ...DOTS, scene: 'messaggio', over: 'accent', ink: 'white', hl: 'electric', pen: 'lime', font: 'mono', weight: 500, tracking: -0.02, valign: 'center', em: 1.85, lineHeight: 1.36, dot: false, author: 'chat', sample: 8 }),
  T('bozza', 'puntini', { it: 'Bozza', en: 'Draft' }, { ...DOTS, scene: 'bozza', valign: 'center', em: 2.25, author: 'draft', sample: 5 }),
  T('quadrante', 'puntini', { it: 'Quadrante', en: 'Dial' }, { ...DOTS, scene: 'quadrante', align: 'center', valign: 'center', em: 1.9, lineHeight: 1.06, author: 'under', sample: 11 }),
  T('retino', 'puntini', { it: 'Retino', en: 'Halftone' }, { ...DOTS, scene: 'retino', weight: 500, em: 2.5, author: 'under', sample: 17 }),
  T('sipario', 'puntini', { it: 'Sipario', en: 'Curtain' }, { ...DOTS, scene: 'sipario', paper: 'marmo-nero', ink: 'white', hl: 'electric', align: 'center', valign: 'center', em: 2.55, author: 'under', sample: 3 }),

  // Notte
  T('polvere', 'notte', { it: 'Polvere', en: 'Dust' }, { ...NIGHT, font: 'bodoni', italic: true, weight: 500, tracking: -0.01, box: [0.096, 0.12, 0.808, 0.76], em: 2.1, lineHeight: 1.12, author: 'label', labelDot: true, labelWork: 'below', labelGap: 1.4, haze: { x: 0.5, y: 0.42, color: '#17171A', stop: 0.68 }, dust: 64, sample: 1 }),
  T('orizzonte', 'notte', { it: 'Orizzonte', en: 'Horizon' }, { ...NIGHT, font: 'montserrat', weight: 700, tracking: -0.025, box: [0.092, 0.06, 0.816, 0.52], em: 1.55, lineHeight: 1.12, author: 'label', labelGap: 1.2, decor: ['horizon'], dust: 44, dustTop: 0.6, sample: 12 }),
  T('sfera', 'notte', { it: 'Sfera', en: 'Sphere' }, { ...NIGHT, font: 'montserrat', weight: 300, tracking: -0.035, align: 'left', valign: 'bottom', box: [0.083, 0.4, 0.834, 0.527], em: 2.6, lineHeight: 1.02, author: 'bodoni', haze: { x: 0.82, y: 0.08, color: '#151518', stop: 0.62 }, decor: ['sphere'], dust: 26, sample: 2 }),
  T('fantasma', 'notte', { it: 'Fantasma', en: 'Ghost letters' }, { ...NIGHT, font: 'montserrat', weight: 800, tracking: -0.035, align: 'left', valign: 'top', box: [0.083, 0.073, 0.834, 0.62], em: 1.85, lineHeight: 1.02, dot: true, marks: 'key-g', author: 'label', labelTop: true, dust: 20, sample: 3 }),
  T('fumo', 'notte', { it: 'Fumo', en: 'Smoke' }, { ...NIGHT, font: 'bodoni', italic: true, weight: 500, align: 'left', valign: 'bottom', box: [0.083, 0.4, 0.667, 0.527], em: 1.95, lineHeight: 1.12, author: 'label', decor: ['smoke'], dust: 22, sample: 13 }),
  T('vetro', 'notte', { it: 'Vetro', en: 'Glass' }, { ...NIGHT, font: 'montserrat', weight: 600, tracking: -0.02, align: 'left', em: 1.45, lineHeight: 1.16, author: 'glass', decor: ['glass'], dust: 16, sample: 17 }),

  // Studio
  T('impulso', 'studio', { it: 'Impulso', en: 'Pulse' }, { ...NIGHT, font: 'montserrat', weight: 800, tracking: -0.035, align: 'left', valign: 'bottom', box: [0.1175, 0.35, 0.8025, 0.57], em: 2.2, lineHeight: 0.98, dot: true, author: 'label', decor: ['rules', 'pulse', 'pagelabel'], dust: 12, sample: 0 }),
  T('evidenza', 'studio', { it: 'Evidenza', en: 'Blue highlight' }, { ...NIGHT, font: 'montserrat', weight: 800, tracking: -0.03, align: 'left', box: [0.083, 0.1, 0.834, 0.8], em: 2.05, lineHeight: 1.1, dot: true, marks: 'key-b', author: 'label', labelGap: 1.5, dust: 24, sample: 4 }),
  T('numero', 'studio', { it: 'Numero', en: 'Number' }, { ...NIGHT, font: 'montserrat', weight: 300, tracking: -0.01, align: 'left', valign: 'top', box: [0.083, 0.4, 0.834, 0.45], em: 1.35, lineHeight: 1.3, author: 'label', decor: ['bignumber', 'counter'], dust: 14, sample: 16 }),
  T('richiami', 'studio', { it: 'Richiami', en: 'Callouts' }, { ...NIGHT, font: 'bodoni', italic: true, weight: 500, box: [0.108, 0.2, 0.784, 0.6], em: 2, lineHeight: 1.14, author: 'callouts', dust: 20, sample: 14 }),
  T('matrice', 'studio', { it: 'Matrice', en: 'Dot matrix' }, { ...NIGHT, font: 'montserrat', weight: 600, tracking: -0.02, align: 'left', valign: 'bottom', box: [0.083, 0.45, 0.834, 0.477], em: 1.6, lineHeight: 1.16, author: 'label', labelColor: '#6F96FF', decor: ['matrix'], dust: 10, sample: 18 }),
  T('giorno', 'studio', { it: 'Giorno', en: 'Day' }, { ...NIGHT, paper: 'giorno', ink: 'black', font: 'montserrat', weight: 800, tracking: -0.035, align: 'left', valign: 'bottom', box: [0.1175, 0.35, 0.8025, 0.57], em: 1.75, lineHeight: 1.04, dot: true, marks: 'key-b', boxStyle: 'blue', author: 'label', decor: ['rules', 'pagelabel'], sample: 8 }),

  // Pagine di libro
  T('classico', 'book', { it: 'Classico', en: 'Classic' }, { paper: 'gray', marks: 'all', hl: 'lime', pageNumber: true, sample: 0 }),
  T('giallo', 'book', { it: 'Evidenziatore giallo', en: 'Yellow marker' }, { paper: 'white', marks: 'all+u', hl: 'yellow', pen: 'red', sample: 1 }),
  T('penna-rossa', 'book', { it: 'Penna rossa', en: 'Red pen' }, { paper: 'ivory', marks: 'key-u', pen: 'red', sample: 2 }),
  T('matita', 'book', { it: 'Matita', en: 'Pencil' }, { paper: 'ivory', italic: true, align: 'left', marks: 'key-u', pen: 'pencil', author: 'note', decor: ['pencilLine'], sample: 3 }),
  T('corsivo', 'book', { it: 'Corsivo', en: 'Italic' }, { paper: 'white', font: 'cormorant', italic: true, size: 1.1, author: 'caps', light: 'flat', sample: 13 }),
  T('tascabile', 'book', { it: 'Tascabile', en: 'Paperback' }, { paper: 'thin', font: 'baskerville', align: 'justify', size: 0.72, marks: 'tail-h', hl: 'yellow', runningHead: true, pageNumber: true, sample: 4 }),
  T('capitolo', 'book', { it: 'Inizio capitolo', en: 'Chapter opening' }, { paper: 'ivory', layout: 'chapter', align: 'left', pageNumber: true, sample: 5 }),
  T('poesia', 'book', { it: 'Poesia', en: 'Poem' }, { paper: 'white', layout: 'poem', italic: true, author: 'right', light: 'flat', sample: 16 }),
  T('libro-aperto', 'book', { it: 'Libro aperto', en: 'Open book' }, { surface: 'spread', paper: 'ivory', size: 0.9, marks: 'key-h', hl: 'yellow', pageNumber: true, sample: 17 }),
  T('orecchia', 'book', { it: 'Orecchia', en: 'Dog-ear' }, { paper: 'gray', marks: 'all', hl: 'lime', size: 1.1, decor: ['dogear'], sample: 14 }),
  T('ingiallito', 'book', { it: 'Ingiallito', en: 'Aged' }, { paper: 'aged', ink: 'sepia', marks: 'key-d', pen: 'brown', light: 'warm', author: 'caps', sample: 7 }),
  T('penombra', 'book', { it: 'Penombra', en: 'Low light' }, { paper: 'gray', light: 'dim', sample: 12 }),

  // Carte speciali
  T('kraft', 'special', { it: 'Kraft', en: 'Kraft' }, { paper: 'kraft', marks: 'all', hl: 'lime', gutter: false, sample: 8 }),
  T('pergamena', 'special', { it: 'Pergamena', en: 'Parchment' }, { paper: 'parchment', font: 'aurore', ink: 'brown', light: 'warm', author: 'sign', gutter: false, sample: 9 }),
  T('carta-nera', 'special', { it: 'Carta nera', en: 'Black paper' }, { paper: 'black', font: 'caveat', ink: 'white', marks: 'key-u', pen: 'lime', light: 'flat', author: 'hand', gutter: false, sample: 1 }),
  T('cotone', 'special', { it: 'Carta di cotone', en: 'Cotton paper' }, { surface: 'object', desk: 'linen', shape: 'cotton', paper: 'cotton', rotate: -1, font: 'cormorant', size: 1.05, author: 'caps', decor: ['letterpress'], sample: 11 }),
  T('lettera-azzurra', 'special', { it: 'Lettera azzurra', en: 'Blue letter' }, { paper: 'blue', font: 'homemade', ink: 'blue', align: 'left', author: 'sign', light: 'flat', gutter: false, decor: ['folds'], sample: 15 }),
  T('giornale', 'special', { it: 'Ritaglio di giornale', en: 'Newspaper clipping' }, { surface: 'object', desk: 'dark', shape: 'clipping', paper: 'news', rotate: -3, font: 'baskerville', weight: 700, upper: true, size: 0.9, lineHeight: 1.18, author: 'caps', decor: ['columns'], sample: 10 }),

  // Quaderni
  T('righe', 'notebook', { it: 'Quaderno a righe', en: 'Ruled notebook' }, { paper: 'notebook', ruling: 'lines', margin: true, font: 'caveat', ink: 'blue', align: 'left', layout: 'lines', author: 'hand', pen: 'red', light: 'flat', gutter: false, sample: 0 }),
  T('quadretti', 'notebook', { it: 'Quadretti', en: 'Grid paper' }, { paper: 'notebook', ruling: 'grid', font: 'nothing', ink: 'graphite', marks: 'key-c', pen: 'red', author: 'hand', light: 'flat', gutter: false, sample: 2 }),
  T('taccuino', 'notebook', { it: 'Taccuino a puntini', en: 'Dot journal' }, { paper: 'cream', ruling: 'dots', font: 'caveat', marks: 'key-u', pen: 'black', author: 'hand', light: 'flat', gutter: false, sample: 18 }),
  T('diario', 'notebook', { it: 'Diario', en: 'Diary' }, { paper: 'cream', ruling: 'diary', font: 'homemade', ink: 'graphite', align: 'left', layout: 'lines', author: 'sign', light: 'flat', gutter: false, decor: ['date'], sample: 3 }),
  T('post-it', 'notebook', { it: 'Post-it sul libro', en: 'Sticky note' }, { surface: 'object', desk: 'page', shape: 'sticky', paper: 'sticky', rotate: 4, font: 'caveat', size: 1.05, author: 'hand', sample: 19 }),
  T('cartoncino', 'notebook', { it: 'Cartoncino', en: 'Index card' }, { surface: 'object', desk: 'kraft', shape: 'card', paper: 'card', rotate: -2, ruling: 'index', font: 'typewriter', align: 'left', valign: 'top', author: 'typed', sample: 4 }),

  // Archivio
  T('dattiloscritto', 'archive', { it: 'Dattiloscritto', en: 'Typescript' }, { paper: 'cream', font: 'typewriter', align: 'left', author: 'typed', light: 'flat', sample: 6 }),
  T('biblioteca', 'archive', { it: 'Scheda di biblioteca', en: 'Library card' }, { surface: 'object', desk: 'wood', shape: 'libcard', paper: 'libcard', rotate: 2, font: 'typewriter', size: 0.85, align: 'left', valign: 'top', author: 'typed', light: 'warm', decor: ['libcard'], sample: 7 }),
  T('cartolina', 'archive', { it: 'Cartolina', en: 'Postcard' }, { surface: 'object', desk: 'green', shape: 'postcard', paper: 'postcard', rotate: -3, font: 'caveat', ink: 'blue', align: 'left', author: 'hand', decor: ['postcard'], sample: 9 }),
  T('ex-libris', 'archive', { it: 'Ex libris', en: 'Ex libris' }, { paper: 'ivory', decor: ['stamp'], sample: 5 }),

  // Scrivania
  T('nastro', 'desk', { it: 'Nastro adesivo', en: 'Taped' }, { surface: 'object', desk: 'kraft', shape: 'sheet', paper: 'white', rotate: -2, marks: 'key-h', hl: 'yellow', decor: ['tape'], sample: 14 }),
  T('graffetta', 'desk', { it: 'Graffetta', en: 'Paper clip' }, { paper: 'gray', marks: 'all', hl: 'yellow', decor: ['clip'], sample: 4 }),
  T('caffe', 'desk', { it: 'Macchia di caffè', en: 'Coffee stain' }, { paper: 'ivory', marks: 'key-u', pen: 'black', decor: ['coffee'], sample: 11 }),
  T('strappata', 'desk', { it: 'Pagina strappata', en: 'Torn page' }, { surface: 'object', desk: 'dark', shape: 'torn', paper: 'white', sample: 2 }),
  T('segnalibro', 'desk', { it: 'Segnalibro', en: 'Bookmark' }, { surface: 'object', desk: 'page', shape: 'bookmark', paper: 'cream', font: 'cormorant', italic: true, size: 0.9, author: 'caps', decor: ['hole'], sample: 14 }),
  T('lampada', 'desk', { it: 'Luce di lampada', en: 'Lamp light' }, { paper: 'gray', light: 'lamp', sample: 12 }),

  // Minimal
  T('minimal', 'minimal', { it: 'Solo testo', en: 'Text only' }, { paper: 'white', size: 0.55, light: 'flat', sample: 2 }),
  T('una-parola', 'minimal', { it: 'Una parola', en: 'One word' }, { paper: 'gray', layout: 'word', marks: 'all', hl: 'lime', sample: -1 }),
  T('grande', 'minimal', { it: 'Grande', en: 'Big type' }, { paper: 'ivory', layout: 'big', align: 'left', valign: 'bottom', lineHeight: 1.02, pageNumber: true, sample: 6 }),
  T('epigrafe', 'minimal', { it: 'Epigrafe', en: 'Epigraph' }, { paper: 'white', layout: 'epigraph', italic: true, align: 'right', valign: 'top', author: 'caps', light: 'flat', sample: 16 }),
];

// I template dell'account gratuito: tutti gli altri si provano, ma per scaricarli serve il Pro (vedi CITES_FREE_COUNT).
const FREE = new Set(['parola', 'polvere', 'giorno', 'corsivo', 'tascabile', 'poesia', 'penombra', 'pergamena', 'cotone', 'lettera-azzurra', 'giornale', 'dattiloscritto', 'caffe']);

/** Vero se il template si può scaricare anche con l'account gratuito. */
export const isFree = (template) => FREE.has(template.id);

/** Template di partenza, e quello usato al posto di uno che non esiste più. */
export const DEFAULT_TEMPLATE = 'parola';

export const TEMPLATE_BY_ID = Object.fromEntries(TEMPLATES.map((template) => [template.id, template]));

export function getTemplate(id) {
  return TEMPLATE_BY_ID[id] ?? TEMPLATE_BY_ID[DEFAULT_TEMPLATE];
}

/** Template Notte e Studio: usano night.js per sfondo, etichette e segni. */
export function isNight(template) {
  return template.family === 'notte' || template.family === 'studio';
}

/** Template Carta e puntini: usano dots.js per sfondo, etichette e dettagli. */
export function isDots(template) {
  return template.scene !== null;
}

export function templateName(template, lang) {
  return template.name[lang] ?? template.name.it;
}
