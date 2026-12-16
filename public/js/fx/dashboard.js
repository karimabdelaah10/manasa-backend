/* =========================================================
   Dashboard motion, in the platform's language:
   - the logo's sound waves move (logo-waves.js) and its mushaf turns a page (pageturn.js)
   - the line symbols draw themselves on the deep panels (symbols.js)
   - cards, rows and the numbers come in one after another (GSAP)
   - a decision that went through sends up a few stars (sparkle.js)
   ========================================================= */
(function (M) {
  'use strict';

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function counters() {
    document.querySelectorAll('[data-count]').forEach(function (el) {
      var to = parseInt(el.dataset.count, 10) || 0;
      if (reduce || !window.gsap || !to) { el.textContent = to; return; }
      var o = { v: 0 }; el.textContent = 0;
      gsap.to(o, { v: to, duration: Math.min(1.6, .6 + to * .05), ease: 'power2.out', delay: .35,
        onUpdate: function () { el.textContent = Math.round(o.v); } });
    });
  }

  function reveal() {
    if (reduce || !window.gsap) return;
    var groups = [
      '.top > *', '.stats > *', '.filters > *',
      '.main .card', '.row-link', '.table tbody tr', '.kv > *', '.week .day', '.choices > *', '.pager'
    ];
    var tl = gsap.timeline({ delay: .15, defaults: { ease: 'power3.out' } });
    groups.forEach(function (sel, i) {
      var els = document.querySelectorAll(sel);
      if (!els.length) return;
      tl.from(els, { y: 16, autoAlpha: 0, duration: .55, stagger: Math.min(.06, .5 / els.length), clearProps: 'transform,opacity,visibility' }, i ? '<0.08' : 0);
    });
    var side = document.querySelectorAll('.side .brand, .side .nav > *, .side .me');
    if (side.length) gsap.from(side, { x: 18, autoAlpha: 0, duration: .5, stagger: .05, ease: 'power3.out', clearProps: 'all' });
    var card = document.querySelectorAll('.login-card > *');
    if (card.length) gsap.from(card, { y: 14, autoAlpha: 0, duration: .55, stagger: .06, delay: .2, ease: 'power3.out', clearProps: 'all' });
  }

  /* the success message after a decision: stars fly off it */
  function celebrate() {
    var ok = document.querySelector('.flash.ok');
    if (ok && M.sparkle) setTimeout(function () { M.sparkle(ok, 18); }, 700);
  }

  /* a symbols layer behind the content of every white card / table (must run before Symbols.init).
     Under 860px the cards get half the density. */
  var CARD_DENSITY = .3;
  function cardDensity() { return window.innerWidth < 860 ? CARD_DENSITY / 2 : CARD_DENSITY; }
  function cardLayers() {
    if (reduce) return;
    document.querySelectorAll('.main .card').forEach(function (card) {
      var layer = document.createElement('div');
      layer.className = 'symbols-layer card-symbols';
      layer.setAttribute('data-symbols', 'card');
      layer.setAttribute('aria-hidden', 'true');
      layer.dataset.density = cardDensity();
      card.classList.add('has-symbols');
      card.insertBefore(layer, card.firstChild);
    });
    /* registered before Symbols' own resize handler, so the new density is read when it refills */
    window.addEventListener('resize', function () {
      var d = cardDensity();
      document.querySelectorAll('.card-symbols').forEach(function (l) { l.dataset.density = d; });
    });
  }

  /* small bursts of stars (6) on the light surfaces */
  function bursts() {
    if (reduce || !M.sparkle) return;
    /* a filter tab, just before the page change */
    document.querySelectorAll('.seg a').forEach(function (a) {
      a.addEventListener('click', function (e) {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        M.sparkle(a, 6);
      });
    });
    /* Enter in the search box */
    var q = document.querySelector('.search input[name="q"]');
    if (q) q.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.isComposing) M.sparkle(q.closest('.search') || q, 6);
    });
    /* the first time the pointer enters a white stat card: once per card per visit */
    document.querySelectorAll('.stat:not(.accent)').forEach(function (s) {
      s.addEventListener('pointerenter', function () { M.sparkle(s, 6); }, { once: true });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    cardLayers();
    M.Waves && M.Waves.init();
    M.Symbols && M.Symbols.init();
    reveal();
    counters();
    celebrate();
    bursts();
  });
})(window.Manasa = window.Manasa || {});
