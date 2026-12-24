// Conteggi anonimi, senza cookie: i totali mostrati in home (/api/counter) e le statistiche del giorno (/api/visits).

const ENDPOINT = '/api/counter';
const VISITS = '/api/visits';
const FLAG = 'cites:counted';

export async function readCounter() {
  try {
    const response = await fetch(ENDPOINT, { cache: 'no-store', headers: { Accept: 'application/json' } });
    if (!response.ok) return null;
    const data = await response.json();
    return Number.isFinite(data.people) && Number.isFinite(data.images) ? data : null;
  } catch {
    return null;
  }
}

/** Da chiamare dopo un download o una condivisione riusciti. */
export async function recordExport(pages) {
  let first;
  try {
    first = !localStorage.getItem(FLAG);
  } catch {
    first = false;
  }
  try {
    const response = await fetch(ENDPOINT, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ pages, first }),
      keepalive: true,
    });
    const data = await response.json();
    if (response.ok && first) {
      try {
        localStorage.setItem(FLAG, '1');
      } catch {
        /* nessun problema */
      }
    }
    return Number.isFinite(data.images) ? data : null;
  } catch {
    return null;
  }
}

/* ---------- Statistiche del giorno (vedi includes/Stats.php) ---------- */

/** Il sito da cui si arriva: solo il nome, mai l'indirizzo. Vuoto se non si sa o se è Cites stesso. */
export function referrerHost(referrer, ownHost) {
  try {
    const host = new URL(referrer).hostname.toLowerCase();
    return host === ownHost ? '' : host;
  } catch {
    return '';
  }
}

/** Il nome messo in coda ai link pubblicati (?da=ig-bio), come su alextesta.space. */
export function campaignName(search) {
  const params = new URLSearchParams(search);
  const name = params.get('da') || params.get('utm_source') || '';
  return name.toLowerCase().replace(/[^a-z0-9_-]/g, '').slice(0, 24);
}

/** Non si aspetta la risposta e un errore non si vede: le statistiche non devono mai disturbare la pagina. */
function count(event) {
  fetch(VISITS, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ...event, l: document.documentElement.lang }),
    keepalive: true,
    // Un link condiviso contiene la frase: l'indirizzo della pagina non deve partire nemmeno come Referer.
    referrerPolicy: 'origin',
  }).catch(() => {});
}

/** Una visita per pagina aperta ('home' o 'create'), appena la scheda è davvero sullo schermo. */
export function recordVisit(page) {
  // La provenienza si legge subito: l'editor toglie i parametri dall'indirizzo.
  const visit = { e: 'visit', p: page, r: referrerHost(document.referrer, window.location.hostname), c: campaignName(window.location.search) };
  const whenVisible = () => {
    if (document.visibilityState !== 'visible') return;
    document.removeEventListener('visibilitychange', whenVisible);
    count(visit);
  };
  document.addEventListener('visibilitychange', whenVisible);
  whenVisible();
}

/** Da chiamare dopo un 'download' o uno 'share' riusciti. */
export function recordTemplate(action, template) {
  count({ e: action, t: template });
}
