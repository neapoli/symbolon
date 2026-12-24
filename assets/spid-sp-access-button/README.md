# Pulsante «Entra con SPID»

File del pulsante ufficiale di AgID / Developers Italia, versione **v.1.11** (05/11/2025):
https://github.com/italia/spid-sp-access-button

Copiati senza modifiche da `src/production/` (css, js, img, fonts). Licenze in `LICENSE.md`: EUPL 1.2, con parti MIT e il font Titillium in SIL OFL 1.1; i loghi sono marchi dei rispettivi titolari, il logo SPID è di AgID.

Non c'è `spid-idps.js`, che caricherebbe l'elenco dei gestori dal browser: Sýmbolon scrive l'elenco nella pagina, preso dal registro AgID con la firma verificata. jQuery è quello di Drupal (`core/jquery`).
