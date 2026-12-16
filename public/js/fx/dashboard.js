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

  document.addEventListener('DOMContentLoaded', function () {
    M.Waves && M.Waves.init();
    M.Symbols && M.Symbols.init();
    reveal();
    counters();
    celebrate();
  });
})(window.Manasa = window.Manasa || {});
