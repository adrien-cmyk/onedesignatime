/* ============================================================================
   One Design a Time — comportements front (public)
   ============================================================================ */
(function () {
  'use strict';
  var ODAT = window.ODAT || { state: { lot: null }, photos: [] };
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var CHF = function (n) { return 'CHF ' + Number(n).toLocaleString('fr-CH').replace(/\s/g, '’') + '.–'; };

  /* ------------------------------------------------ COMPTE À REBOURS ------- */
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fmtDelta(sec) {
    if (sec <= 0) return '0';
    var d = Math.floor(sec / 86400); sec -= d * 86400;
    var h = Math.floor(sec / 3600); sec -= h * 3600;
    var m = Math.floor(sec / 60); var s = sec - m * 60;
    if (d > 0) return d + 'j ' + pad(h) + 'h ' + pad(m) + 'm';
    return pad(h) + 'h ' + pad(m) + 'm ' + pad(s) + 's';
  }
  var clock = { skew: 0 }; // état serveur ↔ client
  function serverNow() { return Math.floor(Date.now() / 1000) + clock.skew; }

  function tickCountdown() {
    var el = $('.js-countdown');
    if (!el || !ODAT.state.lot) return;
    var st = ODAT.state.lot.statut;
    var valEl = $('.js-cdval', el);
    if (st === 'en_cours' && valEl) {
      var left = (ODAT.state.lot.date_fin || 0) - serverNow();
      valEl.textContent = fmtDelta(left);
      if (left <= 0) { location.reload(); }
    }
  }

  /* ------------------------------------------------ ÉTAT LIVE (polling) --- */
  function applyState(s) {
    if (!s || !s.lot) return;
    ODAT.state = s;
    clock.skew = (s.now || Math.floor(Date.now() / 1000)) - Math.floor(Date.now() / 1000);
    var lot = s.lot;
    var amount = $('.js-amount'); if (amount) amount.textContent = CHF(lot.montant);
    var plabel = $('.js-pricelabel'); if (plabel) plabel.textContent = lot.nb_encheres ? 'Enchère actuelle' : 'Prix de départ';
    var info = $('.js-bidsinfo');
    if (info) info.textContent = lot.nb_encheres
      ? (lot.nb_encheres + ' enchère' + (lot.nb_encheres > 1 ? 's' : '') + (lot.meneur ? ' · ' + lot.meneur + ' en tête' : ''))
      : 'Aucune enchère pour l’instant';
    var mn = $('.js-minnext'); if (mn) mn.textContent = CHF(lot.min_next);
    // statut a changé ?
    if (lot.statut !== (document.body.getAttribute('data-st') || lot.statut)) { /* handled on reload */ }
  }
  function poll() {
    fetch('state.php', { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        var prevStatut = ODAT.state.lot ? ODAT.state.lot.statut : null;
        applyState(s);
        if (s.lot && prevStatut && s.lot.statut !== prevStatut) location.reload();
      })
      .catch(function () {});
  }

  /* ------------------------------------------------------- MODALE ENCHÈRE - */
  var modal = $('#bidModal');
  function openBid(isBuy) {
    if (!modal || !ODAT.state.lot) return;
    var lot = ODAT.state.lot;
    $('.js-modalkind').textContent = isBuy ? 'Achat direct' : 'Enchérir';
    $('.js-achat').value = isBuy ? '1' : '';
    var mf = $('.js-montantfield');
    var mInput = mf.querySelector('input');
    if (isBuy) {
      mf.style.display = 'none'; mInput.required = false; mInput.value = lot.prix_direct;
      $('.js-modalamount').textContent = 'Prix d’achat direct : ' + CHF(lot.prix_direct) + '. L’enchère sera close immédiatement.';
      $('.js-submitbid').textContent = 'Confirmer l’achat direct';
    } else {
      mf.style.display = ''; mInput.required = true;
      mInput.min = lot.min_next; mInput.value = lot.min_next; mInput.placeholder = lot.min_next;
      $('.js-modalamount').textContent = 'Enchère minimum : ' + CHF(lot.min_next)
        + (lot.prix_direct ? ' · Achat direct : ' + CHF(lot.prix_direct) : '');
      $('.js-submitbid').textContent = 'Valider mon enchère';
    }
    $('.js-bidmsg').textContent = ''; $('.js-bidmsg').className = 'formmsg js-bidmsg';
    modal.hidden = false; document.body.style.overflow = 'hidden';
  }
  function closeModal() { if (modal) { modal.hidden = true; document.body.style.overflow = ''; } }

  var ob = $('.js-openbid'); if (ob) ob.addEventListener('click', function () { openBid(false); });
  var obuy = $('.js-openbuy'); if (obuy) obuy.addEventListener('click', function () { openBid(true); });
  $$('.js-close').forEach(function (b) { b.addEventListener('click', closeModal); });
  if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); closeLb(); } });

  var bidForm = $('.js-bidform');
  if (bidForm) bidForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = $('.js-bidmsg'); var btn = $('.js-submitbid');
    msg.textContent = ''; msg.className = 'formmsg js-bidmsg';
    btn.disabled = true; var old = btn.textContent; btn.textContent = 'Envoi…';
    fetch('bid.php', { method: 'POST', body: new FormData(bidForm) })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btn.disabled = false; btn.textContent = old;
        if (res.ok) {
          msg.textContent = res.message; msg.className = 'formmsg js-bidmsg is-ok';
          poll();
          setTimeout(function () { closeModal(); if (res.type === 'direct') location.reload(); }, 2200);
        } else {
          msg.textContent = res.message || 'Une erreur est survenue.'; msg.className = 'formmsg js-bidmsg is-err';
          if (res.min) { var mi = bidForm.querySelector('[name=montant]'); if (mi) { mi.min = res.min; mi.value = res.min; } }
          poll();
        }
      })
      .catch(function () { btn.disabled = false; btn.textContent = old; msg.textContent = 'Connexion impossible. Réessayez.'; msg.className = 'formmsg js-bidmsg is-err'; });
  });

  /* ------------------------------------------------------------- CONTACT -- */
  var cForm = $('.js-contact');
  if (cForm) cForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = $('.js-contactmsg'); var btn = cForm.querySelector('button');
    msg.textContent = ''; msg.className = 'formmsg js-contactmsg'; btn.disabled = true;
    fetch('contact.php', { method: 'POST', body: new FormData(cForm) })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btn.disabled = false;
        msg.textContent = res.message || (res.ok ? 'Message envoyé.' : 'Erreur.');
        msg.className = 'formmsg js-contactmsg ' + (res.ok ? 'is-ok' : 'is-err');
        if (res.ok) cForm.reset();
      })
      .catch(function () { btn.disabled = false; msg.textContent = 'Connexion impossible.'; msg.className = 'formmsg js-contactmsg is-err'; });
  });

  /* ------------------------------------------------------------- LIGHTBOX -- */
  var lb = $('#lightbox'), lbImg = $('.js-lbimg'), lbI = 0;
  function openLb(i) { if (!ODAT.photos.length) return; lbI = i; lbImg.src = ODAT.photos[i]; lb.hidden = false; document.body.style.overflow = 'hidden'; }
  function closeLb() { if (lb) { lb.hidden = true; document.body.style.overflow = ''; } }
  function nav(d) { lbI = (lbI + d + ODAT.photos.length) % ODAT.photos.length; lbImg.src = ODAT.photos[lbI]; }
  $$('.js-lightbox').forEach(function (b) { b.addEventListener('click', function () { openLb(parseInt(b.getAttribute('data-i'), 10) || 0); }); });
  var x;
  if ((x = $('.js-lbclose'))) x.addEventListener('click', closeLb);
  if ((x = $('.js-lbprev'))) x.addEventListener('click', function () { nav(-1); });
  if ((x = $('.js-lbnext'))) x.addEventListener('click', function () { nav(1); });
  if (lb) lb.addEventListener('click', function (e) { if (e.target === lb) closeLb(); });
  document.addEventListener('keydown', function (e) {
    if (lb && !lb.hidden) { if (e.key === 'ArrowLeft') nav(-1); if (e.key === 'ArrowRight') nav(1); }
  });

  /* ------------------------------------------------------------- INIT ------ */
  if (ODAT.state && ODAT.state.lot) {
    setInterval(tickCountdown, 1000); tickCountdown();
    setInterval(poll, 20000);
  }
})();
