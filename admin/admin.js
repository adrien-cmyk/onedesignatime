/* ============================================================================
   One Design a Time — Admin : lignes de fiche technique (ajout/suppr/déplacement)
   ============================================================================ */
(function () {
  'use strict';

  function bindRow(row) {
    row.querySelectorAll('[data-move]').forEach(function (b) {
      b.addEventListener('click', function () {
        var dir = b.getAttribute('data-move');
        if (dir === 'up' && row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
        if (dir === 'down' && row.nextElementSibling) row.parentNode.insertBefore(row.nextElementSibling, row);
      });
    });
    var del = row.querySelector('[data-del]');
    if (del) del.addEventListener('click', function () { row.remove(); });
  }

  // relie les lignes existantes
  document.querySelectorAll('.frow').forEach(bindRow);

  // boutons « + Ajouter une ligne »
  document.querySelectorAll('[data-addfiche]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var rows = btn.previousElementSibling; // .rows
      var tpl = document.getElementById('tpl-frow');
      var node = tpl.content.firstElementChild.cloneNode(true);
      rows.appendChild(node);
      bindRow(node);
      node.querySelector('input').focus();
    });
  });

  // garde <details> ouvert après interaction interne (évite fermeture accidentelle)
  document.querySelectorAll('.lot__sum').forEach(function (s) {
    s.addEventListener('click', function () {}); // natif OK
  });
})();
