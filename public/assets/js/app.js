// Comportamenti comuni a tutte le pagine.

import { sprinkleAll } from './dust.js';

export const $ = (selector, root = document) => root.querySelector(selector);
export const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

export const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
export const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
export const hasGsap = () => typeof window.gsap !== 'undefined';

let lenis = null;
export const getLenis = () => lenis;

export function initCommon({ smooth = true } = {}) {
  if (hasGsap()) {
    const plugins = [window.ScrollTrigger, window.SplitText].filter(Boolean);
    window.gsap.registerPlugin(...plugins);
  }
  if (smooth && !reduceMotion && typeof window.Lenis !== 'undefined') {
    lenis = new window.Lenis({ lerp: 0.11, smoothWheel: true, anchors: false });
    if (hasGsap() && window.ScrollTrigger) {
      lenis.on('scroll', window.ScrollTrigger.update);
      window.gsap.ticker.add((time) => lenis.raf(time * 1000));
      window.gsap.ticker.lagSmoothing(0);
    } else {
      const raf = (time) => {
        lenis.raf(time);
        requestAnimationFrame(raf);
      };
      requestAnimationFrame(raf);
    }
  }
  sprinkleAll();
  initHeader();
  initMenu();
  initAnchors();
  initCursor();
  initMagnetic();
  initTransitions();
  revealCurtain();
}

/** L'intestazione è fissa solo sui telefoni: lì prende uno sfondo e sparisce scorrendo verso il basso. */
const headerIsFixed = (header) => Boolean(header) && getComputedStyle(header).position === 'fixed';

function initHeader() {
  const header = $('[data-header]');
  if (!header) return;
  let lastY = window.scrollY;
  const update = () => {
    const y = window.scrollY;
    const fixed = headerIsFixed(header);
    header.classList.toggle('is-scrolled', fixed && y > 24);
    const hide = fixed && y > 420 && y > lastY && !header.contains(document.activeElement);
    header.style.transform = hide ? 'translateY(-100%)' : '';
    lastY = y;
  };
  window.addEventListener('scroll', update, { passive: true });
  window.addEventListener('resize', update, { passive: true });
  update();
}

/** Menu a tutto schermo dei telefoni: si chiude con il pulsante, con Esc o scegliendo una voce. */
function initMenu() {
  const toggle = $('[data-menu-toggle]');
  const menu = $('[data-menu]');
  if (!toggle || !menu) return;
  const focusables = () => $$('a[href], button:not([disabled])', menu).filter((node) => node.offsetParent !== null);
  const open = (state) => {
    if (state === !menu.hidden) return;
    menu.hidden = !state;
    toggle.setAttribute('aria-expanded', String(state));
    document.documentElement.style.overflow = state ? 'hidden' : '';
    if (state) {
      lenis?.stop();
      focusables()[0]?.focus();
      if (hasGsap() && !reduceMotion) {
        window.gsap.fromTo(menu, { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.35, ease: 'power2.out' });
        window.gsap.from($$('nav a', menu), { yPercent: 60, autoAlpha: 0, duration: 0.8, stagger: 0.05, ease: 'expo.out', delay: 0.05 });
      }
    } else {
      lenis?.start();
      toggle.focus();
    }
  };
  toggle.addEventListener('click', () => open(true));
  $('[data-menu-close]', menu)?.addEventListener('click', () => open(false));
  menu.addEventListener('click', (event) => {
    if (event.target.closest('a')) open(false);
  });
  menu.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      open(false);
    } else if (event.key === 'Tab') {
      // Il fuoco resta dentro il menu finché è aperto.
      const items = focusables();
      const first = items[0];
      const last = items[items.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });
  window.matchMedia('(min-width: 1024px)').addEventListener?.('change', (event) => {
    if (event.matches) open(false);
  });
}

function initAnchors() {
  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href*="#"]');
    if (!link) return;
    const url = new URL(link.href, window.location.href);
    if (url.pathname !== window.location.pathname || !url.hash) return;
    const target = document.getElementById(decodeURIComponent(url.hash.slice(1)));
    if (!target) return;
    event.preventDefault();
    const header = $('[data-header]');
    const offset = headerIsFixed(header) ? -header.offsetHeight : 0;
    if (lenis) lenis.scrollTo(target, { offset, duration: 1.4 });
    else target.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth' });
    history.replaceState(null, '', url.hash);
    target.setAttribute('tabindex', '-1');
    target.focus({ preventScroll: true });
  });
}

function initCursor() {
  const cursor = $('.cursor');
  if (!cursor || !finePointer || reduceMotion) return;
  let x = -100;
  let y = -100;
  let cx = x;
  let cy = y;
  window.addEventListener('pointermove', (event) => {
    x = event.clientX;
    y = event.clientY;
    cursor.classList.add('is-visible');
    const target = event.target.closest('a, button, [data-cursor], label, input, textarea, canvas[data-preview]');
    cursor.classList.toggle('is-hover', Boolean(target) && !event.target.closest('input, textarea, canvas[data-preview]'));
  });
  document.addEventListener('pointerleave', () => cursor.classList.remove('is-visible'));
  const tick = () => {
    cx += (x - cx) * 0.22;
    cy += (y - cy) * 0.22;
    cursor.style.transform = `translate3d(${cx}px, ${cy}px, 0)`;
    requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
}

function initMagnetic() {
  if (!finePointer || reduceMotion) return;
  $$('[data-magnetic]').forEach((element) => {
    element.addEventListener('pointermove', (event) => {
      const rect = element.getBoundingClientRect();
      const dx = (event.clientX - rect.left - rect.width / 2) * 0.22;
      const dy = (event.clientY - rect.top - rect.height / 2) * 0.3;
      element.style.transform = `translate(${dx.toFixed(1)}px, ${dy.toFixed(1)}px)`;
    });
    element.addEventListener('pointerleave', () => {
      element.style.transform = '';
    });
  });
}

function initTransitions() {
  const curtain = $('.page-curtain');
  if (!curtain) return;
  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-transition]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const url = new URL(link.href, window.location.href);
    if (url.origin !== window.location.origin || reduceMotion || !hasGsap()) return;
    event.preventDefault();
    try {
      sessionStorage.setItem('cites:curtain', '1');
    } catch {
      /* niente tendina all'arrivo */
    }
    window.gsap.fromTo(curtain, { yPercent: 100, visibility: 'visible' }, {
      yPercent: 0,
      duration: 0.55,
      ease: 'expo.inOut',
      onComplete: () => {
        window.location.href = url.href;
      },
    });
  });
  // Tornando indietro dalla cache del browser la tendina deve essere nascosta.
  window.addEventListener('pageshow', (event) => {
    if (event.persisted && hasGsap()) window.gsap.set(curtain, { yPercent: 100, visibility: 'hidden' });
  });
}

function revealCurtain() {
  const root = document.documentElement;
  const curtain = $('.page-curtain');
  if (!curtain || !root.classList.contains('curtain-in')) return;
  if (!hasGsap() || reduceMotion) {
    root.classList.remove('curtain-in');
    return;
  }
  window.gsap.set(curtain, { yPercent: 0, visibility: 'visible' });
  root.classList.remove('curtain-in');
  window.gsap.to(curtain, { yPercent: -100, duration: 0.8, ease: 'expo.inOut', delay: 0.05, onComplete: () => window.gsap.set(curtain, { visibility: 'hidden' }) });
}

/** Comparsa degli elementi [data-reveal] e righe dei titoli [data-split]. */
export function initReveals(root = document) {
  const html = document.documentElement;
  if (!hasGsap() || reduceMotion || !window.ScrollTrigger) {
    html.classList.add('anim-ready');
    return;
  }
  const { gsap } = window;
  // Prima di creare le animazioni "from": così leggono lo stato finale visibile.
  html.classList.add('anim-ready');
  $$('[data-split]', root).forEach((element) => {
    if (!window.SplitText) return;
    window.SplitText.create(element, {
      type: 'lines',
      mask: 'lines',
      autoSplit: true,
      onSplit(self) {
        return gsap.from(self.lines, {
          yPercent: 108,
          duration: 1.15,
          ease: 'expo.out',
          stagger: 0.09,
          scrollTrigger: { trigger: element, start: 'top 86%', once: true },
        });
      },
    });
  });
  $$('[data-reveal]', root).forEach((element) => {
    if (element.closest('[data-hero]')) return;
    gsap.from(element, {
      y: 26,
      autoAlpha: 0,
      duration: 1,
      ease: 'expo.out',
      scrollTrigger: { trigger: element, start: 'top 90%', once: true },
    });
  });
}

/* ---------- Notifiche ---------- */

export function toast(message, { timeout = 4600 } = {}) {
  const host = $('[data-toasts]') ?? document.body.appendChild(Object.assign(document.createElement('div'), { className: 'pointer-events-none fixed inset-x-0 bottom-6 z-[70] flex justify-center px-4' }));
  host.setAttribute('aria-live', 'polite');
  const item = document.createElement('p');
  item.className = 'pointer-events-auto max-w-md rounded-full bg-paper px-5 py-3 text-center text-sm font-semibold text-night shadow-[0_24px_50px_-20px_rgba(0,0,0,0.9)]';
  item.textContent = message;
  host.replaceChildren(item);
  if (hasGsap() && !reduceMotion) window.gsap.from(item, { y: 24, autoAlpha: 0, duration: 0.6, ease: 'expo.out' });
  setTimeout(() => {
    if (!item.isConnected) return;
    if (hasGsap() && !reduceMotion) window.gsap.to(item, { y: 12, autoAlpha: 0, duration: 0.35, onComplete: () => item.remove() });
    else item.remove();
  }, timeout);
}
