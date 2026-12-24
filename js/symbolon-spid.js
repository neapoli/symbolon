/**
 * @file
 * Gestori SPID in ordine casuale, come chiedono le regole del pulsante.
 *
 * L'ordine si cambia nel browser perché la pagina di accesso può essere in
 * cache: scritto dal server, sarebbe uguale per tutti.
 */
(function (once) {
  'use strict';
  Drupal.behaviors.symbolonSpid = {
    attach: function (context) {
      once('symbolon-spid', 'ul.symbolon-spid-casuale', context).forEach(function (lista) {
        var gestori = Array.prototype.slice.call(lista.querySelectorAll('li.spid-idp-button-link'));
        for (var i = gestori.length - 1; i > 0; i--) {
          var j = Math.floor(Math.random() * (i + 1));
          var tmp = gestori[i];
          gestori[i] = gestori[j];
          gestori[j] = tmp;
        }
        gestori.reverse().forEach(function (li) {
          lista.insertBefore(li, lista.firstChild);
        });
      });
    }
  };
})(once);
