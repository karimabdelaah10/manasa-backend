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
  var phone = window.matchMedia('(max-width: 1080px)');          /* the same breakpoint as manasa-frontend's app shell */
  var root = document.documentElement;
  function haptic(ms) { if (navigator.vibrate) { try { navigator.vibrate(ms || 8); } catch (e) {} } }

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
      /* on phones the decision card is a bottom sheet: its own transform must not be touched */
      var els = Array.prototype.filter.call(document.querySelectorAll(sel), function (el) { return !(phone.matches && (el.classList.contains('decision') || el.classList.contains('cred-sheet') || el.classList.contains('acct-sheet'))); });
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

  /* ---------- phones: the "المزيد" tab opens the full menu with a circle reveal from the tab (as manasa-frontend/js/header.js) ---------- */
  function moreMenu() {
    var toggle = document.querySelector('[data-menu-toggle]'), menu = document.querySelector('[data-mobile-menu]');
    if (!toggle || !menu) return;
    var items = menu.querySelectorAll('li, .menu-actions');
    function open() {
      var r = toggle.getBoundingClientRect();
      menu.style.setProperty('--origin-x', (r.left + r.width / 2) + 'px');
      menu.style.setProperty('--origin-y', (r.top + r.height / 2) + 'px');
      menu.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      root.style.overflow = 'hidden';
      if (!reduce && window.gsap) gsap.fromTo(items, { y: 24, opacity: 0 }, { y: 0, opacity: 1, duration: .6, stagger: .05, delay: .2, ease: 'power3.out', overwrite: true, clearProps: 'transform,opacity' });
    }
    function close() {
      menu.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
      root.style.overflow = '';
    }
    toggle.addEventListener('click', function () { haptic(); menu.classList.contains('is-open') ? close() : open(); });
    menu.addEventListener('click', function (e) { if (e.target.closest('a')) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    phone.addEventListener('change', function () { if (!phone.matches) close(); });
    document.querySelectorAll('.tabbar a.tab').forEach(function (t) { t.addEventListener('click', function () { haptic(); }); });
  }

  /* ---------- phones: the decision card is a bottom sheet (grab handle, drag down to close, as manasa-frontend's .sheet) ---------- */
  function decisionSheet() {
    var card = document.getElementById('decision'), fab = document.querySelector('[data-decision-open]'), scrim = document.querySelector('[data-decision-scrim]');
    if (!card || !fab || !scrim || !card.classList.contains('decision')) return;
    function open() {
      if (!phone.matches) return;
      card.classList.add('is-open'); scrim.classList.add('is-on'); document.body.classList.add('decision-open');
      card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true'); card.setAttribute('aria-label', 'تسجيل القرار');
      fab.setAttribute('aria-expanded', 'true'); root.style.overflow = 'hidden'; haptic(10);
    }
    function close() {
      card.classList.remove('is-open', 'is-dragging'); card.style.removeProperty('--drag'); scrim.classList.remove('is-on'); document.body.classList.remove('decision-open');
      card.removeAttribute('role'); card.removeAttribute('aria-modal'); card.removeAttribute('aria-label');
      fab.setAttribute('aria-expanded', 'false'); root.style.overflow = '';
    }
    fab.addEventListener('click', open);
    /* a failed decision reloads the page: reopen the sheet so the error and the typed note are in view */
    if (card.hasAttribute('data-open-on-load')) open();
    scrim.addEventListener('click', close);
    card.querySelector('[data-decision-close]').addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    phone.addEventListener('change', function () { if (!phone.matches) close(); });
    /* drag the sheet down to close it */
    var y0 = null, dy = 0;
    [card.querySelector('.sheet-grab'), card.querySelector('.card-head')].forEach(function (h) {
      h.addEventListener('pointerdown', function (e) {
        if (!phone.matches || e.target.closest('button')) return;
        y0 = e.clientY; dy = 0; card.classList.add('is-dragging'); h.setPointerCapture(e.pointerId);
      });
      h.addEventListener('pointermove', function (e) {
        if (y0 === null) return;
        dy = Math.max(0, e.clientY - y0); card.style.setProperty('--drag', dy + 'px');
      });
      var end = function () {
        if (y0 === null) return;
        y0 = null; card.classList.remove('is-dragging');
        if (dy > 90) close(); else card.style.removeProperty('--drag');
      };
      h.addEventListener('pointerup', end); h.addEventListener('pointercancel', end);
    });
  }

  /* ---------- teacher accounts (brief 099): several bottom sheets on one page (settle, adjustment, payout) ----------
     desktop: the .acct-sheet cards are plain cards on the page. phones: they are bottom sheets opened by [data-sheet-open="id"] */
  function acctSheets() {
    var sheets = document.querySelectorAll('.acct-sheet'), scrim = document.querySelector('[data-sheet-scrim]');
    if (!sheets.length || !scrim) return;
    var current = null;
    function open(card) {
      if (!phone.matches || !card) return;
      if (current) close();
      current = card;
      card.classList.add('is-open'); scrim.classList.add('is-on'); document.body.classList.add('decision-open');
      card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true'); root.style.overflow = 'hidden'; haptic(10);
    }
    function close() {
      if (!current) return;
      current.classList.remove('is-open', 'is-dragging'); current.style.removeProperty('--drag');
      current.removeAttribute('role'); current.removeAttribute('aria-modal');
      current = null; scrim.classList.remove('is-on'); document.body.classList.remove('decision-open'); root.style.overflow = '';
    }
    document.querySelectorAll('[data-sheet-open]').forEach(function (b) {
      b.addEventListener('click', function () { open(document.getElementById(b.dataset.sheetOpen)); });
    });
    scrim.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    phone.addEventListener('change', function () { if (!phone.matches) close(); });
    sheets.forEach(function (card) {
      var x = card.querySelector('[data-sheet-close]');
      if (x) x.addEventListener('click', close);
      if (card.hasAttribute('data-open-on-load')) open(card);      /* a refused form reloads the page: show the sheet with its error */
      var y0 = null, dy = 0;
      [card.querySelector('.sheet-grab'), card.querySelector('.card-head')].forEach(function (h) {
        if (!h) return;
        h.addEventListener('pointerdown', function (e) {
          if (!phone.matches || e.target.closest('button')) return;
          y0 = e.clientY; dy = 0; card.classList.add('is-dragging'); h.setPointerCapture(e.pointerId);
        });
        h.addEventListener('pointermove', function (e) { if (y0 === null) return; dy = Math.max(0, e.clientY - y0); card.style.setProperty('--drag', dy + 'px'); });
        var end = function () { if (y0 === null) return; y0 = null; card.classList.remove('is-dragging'); if (dy > 90) close(); else card.style.removeProperty('--drag'); };
        h.addEventListener('pointerup', end); h.addEventListener('pointercancel', end);
      });
    });
  }

  /* ---------- people pages (brief 094) ---------- */

  /* copy button: [data-copy="#id"] copies that element's text */
  function copyButtons() {
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var src = document.querySelector(btn.dataset.copy);
        if (!src) return;
        var text = src.textContent.trim(), label = btn.textContent;
        function done() {
          btn.textContent = btn.dataset.copied || 'تم';
          haptic(10);
          if (M.sparkle && !reduce) M.sparkle(btn, 6);
          setTimeout(function () { btn.textContent = label; }, 1800);
        }
        function fallback() {
          var range = document.createRange(), sel = window.getSelection();
          range.selectNodeContents(src); sel.removeAllRanges(); sel.addRange(range);
          try { if (document.execCommand('copy')) done(); } catch (e) {}
        }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback); else fallback();
      });
    });
  }

  /* a country select shows its phone code and currency symbol next to the fields that use them */
  function countrySelects() {
    document.querySelectorAll('[data-country-select]').forEach(function (sel) {
      var form = sel.closest('form');
      function sync() {
        var o = sel.options[sel.selectedIndex];
        form.querySelectorAll('[data-phone-code]').forEach(function (el) { el.textContent = (o && o.dataset.code) || '—'; });
        form.querySelectorAll('[data-currency-symbol]').forEach(function (el) { el.textContent = (o && o.dataset.currency) || ''; });
      }
      sel.addEventListener('change', sync); sync();
    });
  }

  /* teacher page: a different country while a rate exists -> a warning under the field and a required confirmation
     (the server checks the same: confirm_currency_change) */
  function currencyChange() {
    var form = document.querySelector('[data-currency-form]');
    if (!form) return;
    var sel = form.querySelector('[data-country-select]'), rate = form.querySelector('input[name="hourly_rate"]'),
        box = form.querySelector('[data-currency-warning]'), text = form.querySelector('[data-currency-warning-text]'),
        confirm = form.querySelector('[data-currency-confirm]');
    if (!sel || !rate || !box || !text || !confirm) return;
    function sync() {
      var o = sel.options[sel.selectedIndex], value = rate.value.trim() !== '' ? rate.value.trim() : form.dataset.storedRate;
      var changed = !!form.dataset.storedCountry && sel.value !== '' && sel.value !== form.dataset.storedCountry && value !== '' && value != null;
      box.hidden = !changed; confirm.disabled = !changed; confirm.required = changed;
      if (!changed) { confirm.checked = false; return; }
      var n = parseFloat(value), shown = isNaN(n) ? value : (n % 1 === 0 ? String(n) : n.toFixed(2));
      var oldCur = form.dataset.oldCurrency ? ' (بدل ' + form.dataset.oldCurrency + ')' : '';
      text.textContent = 'السعر هيفضل ' + shown + ' بس بعملة ' + o.dataset.countryName + ' (' + o.dataset.currency + ')' + oldCur + ' من غير تحويل. راجع السعر قبل ما تحفظ.';
    }
    sel.addEventListener('change', sync); rate.addEventListener('input', sync); sync();
  }

  /* the admin's student form: "for" decides which parts show; children can be added and removed */
  function studentForm() {
    var form = document.querySelector('[data-student-form]');
    if (!form) return;
    var sections = form.querySelectorAll('[data-for-section]'), list = form.querySelector('[data-children]'), tpl = form.querySelector('[data-child-template]');
    function sync() {
      var picked = form.querySelector('input[name="for"]:checked'), v = picked ? picked.value : '';
      sections.forEach(function (s) {
        var on = s.dataset.forSection === 'self' ? (v === 'self' || v === 'both') : (v === 'child' || v === 'both');
        s.hidden = !on;
        s.querySelectorAll('input, select, textarea, button').forEach(function (i) { i.disabled = !on; });
      });
    }
    function number() {
      list.querySelectorAll('[data-child]').forEach(function (c, i) { var n = c.querySelector('[data-child-n]'); if (n) n.textContent = i + 1; });
    }
    function nextIndex() {
      var max = -1;
      list.querySelectorAll('[name^="children["]').forEach(function (el) { var m = el.name.match(/^children\[(\d+)\]/); if (m) max = Math.max(max, +m[1]); });
      return max + 1;
    }
    form.addEventListener('change', function (e) { if (e.target.name === 'for') sync(); });
    var add = form.querySelector('[data-child-add]');
    if (add) add.addEventListener('click', function () {
      var wrap = document.createElement('div');
      wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, nextIndex());
      var card = wrap.firstElementChild;
      list.appendChild(card); number(); haptic();
      if (!reduce && window.gsap) gsap.from(card, { y: 16, autoAlpha: 0, duration: .45, ease: 'power3.out', clearProps: 'all' });
      var first = card.querySelector('input'); if (first) first.focus({ preventScroll: false });
    });
    list.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-child-remove]');
      if (!rm || list.querySelectorAll('[data-child]').length < 2) return;
      rm.closest('[data-child]').remove(); number(); haptic();
    });
    sync(); number();
  }

  /* the one-time password card: stars when it opens */
  function credentials() {
    var card = document.querySelector('[data-cred]');
    if (card && M.sparkle && !reduce) setTimeout(function () { M.sparkle(card, 18); }, 500);
  }

  /* councils: weekly slot rows (add / remove), the student picker (search, one-only for individual), the teacher's zone */
  function councilForm() {
    document.querySelectorAll('[data-slots]').forEach(function (list) {
      var scope = list.parentElement, tpl = scope.querySelector('[data-slot-template]'), add = scope.querySelector('[data-slot-add]');
      function nextIndex() {
        var max = -1;
        list.querySelectorAll('[name^="slots["]').forEach(function (el) { var m = el.name.match(/^slots\[(\d+)\]/); if (m) max = Math.max(max, +m[1]); });
        return max + 1;
      }
      if (add) add.addEventListener('click', function () {
        var wrap = document.createElement('div');
        wrap.innerHTML = tpl.innerHTML.replace(/__i__/g, nextIndex());
        var row = wrap.firstElementChild;
        list.appendChild(row); haptic();
        if (!reduce && window.gsap) gsap.from(row, { y: 12, autoAlpha: 0, duration: .4, ease: 'power3.out', clearProps: 'all' });
      });
      list.addEventListener('click', function (e) {
        var rm = e.target.closest('[data-slot-remove]');
        if (!rm || list.querySelectorAll('[data-slot]').length < 2) return;
        rm.closest('[data-slot]').remove(); haptic();
      });
    });

    document.querySelectorAll('[data-picker]').forEach(function (pk) {
      var items = pk.querySelectorAll('[data-picker-item]'), search = pk.querySelector('[data-picker-search]');
      if (search) search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        items.forEach(function (it) { it.hidden = q !== '' && it.dataset.text.toLowerCase().indexOf(q) === -1; });
      });
    });

    var form = document.querySelector('form[data-council-form][action$="/councils"]');
    if (!form) return;
    var picker = form.querySelector('[data-picker]');
    function individual() { var t = form.querySelector('input[name="type"]:checked'); return !!t && t.value === 'individual'; }
    function limit(changed) {
      if (!individual()) return;
      picker.querySelectorAll('input:checked').forEach(function (i) { if (i !== changed) i.checked = false; });
    }
    form.addEventListener('change', function (e) {
      if (e.target.name === 'type') limit(null);
      if (e.target.closest('[data-picker]') && e.target.checked) limit(e.target);
    });
    var sel = form.querySelector('[data-teacher-select]'), zone = form.querySelector('[data-teacher-zone]');
    function syncZone() { var o = sel.options[sel.selectedIndex]; zone.textContent = (o && o.dataset.zone) || '—'; }
    sel.addEventListener('change', syncZone); syncZone();
    limit(null);
  }

  /* the admin's record form: "not held" hides (and stops sending) the per-student part */
  function recordForm() {
    var form = document.querySelector('[data-record-form]');
    if (!form) return;
    var part = form.querySelector('[data-held-section]');
    var why = form.querySelector('[data-reason-section]');      /* the reason is asked only when the halaqa was not held */
    function sync() {
      var picked = form.querySelector('input[data-held]:checked'), on = !picked || picked.value === '1';
      part.hidden = !on;
      part.querySelectorAll('input, select, textarea').forEach(function (i) { i.disabled = !on; });
      if (why) {
        why.hidden = on;
        why.querySelectorAll('select').forEach(function (i) { i.disabled = on; });
      }
    }
    form.addEventListener('change', function (e) { if (e.target.matches('[data-held]')) sync(); });
    sync();
  }

  document.addEventListener('DOMContentLoaded', function () {
    recordForm();
    councilForm();
    copyButtons();
    countrySelects();
    currencyChange();
    studentForm();
    credentials();
    moreMenu();
    decisionSheet();
    acctSheets();
    cardLayers();
    M.Waves && M.Waves.init();
    M.Symbols && M.Symbols.init();
    reveal();
    counters();
    celebrate();
    bursts();
  });
})(window.Manasa = window.Manasa || {});
