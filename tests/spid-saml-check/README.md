# Prove con spid-saml-check

Prove ripetibili della risposta SPID e dell'uscita, in locale con DDEV e il
servizio `spid-saml-check` (`.ddev/docker-compose.spid-saml-check.yaml` del
progetto sviluppo). Non servono ai siti delle scuole.

- `casi.php`: i 108 casi di risposta del validatore (test-suite-1), con gli
  stessi modelli, chiavi di prova e valori predefiniti; per ciascuno dice se
  il sito ha accettato o rifiutato come atteso. Prova anche che una risposta
  accettata non valga una seconda volta, né da un altro browser, né con un
  RelayState diverso.
- `extra.php`: attacchi XSW fatti a mano, DOCTYPE, risposta di un altro
  gestore, messaggi mostrati alla persona, account sconosciuto, uscita dal
  sito e uscita chiesta dal gestore.

## Preparazione

1. `ddev start` con il servizio spid-saml-check; poi `bash prepara.sh` per
   copiare modelli e chiavi di prova del validatore (restano fuori da Git).
2. Metadata dei gestori di prova nella cartella privata:
   `curl -s https://sviluppo.ddev.site:8443/metadata.xml -o private-files/symbolon/spid-saml-check.xml`
   e nelle impostazioni di Sýmbolon, «Gestori di prova», il percorso
   `/var/www/html/private-files/symbolon/spid-saml-check.xml`.
3. Accesso attivo, attributi chiesti almeno `fiscalNumber`, `name`,
   `familyName`, `email` (quelli dei casi del validatore).
4. Un account di prova con il codice fiscale dell'utente del validatore,
   `GDASDV00A01H501J` (scritto con SQL nella tabella del campo, per non
   salvare account esistenti), da cancellare alla fine.

## Esecuzione

Dalla cartella del progetto (i file devono stare sotto `web/` per essere
visti dal contenitore):

```bash
ddev exec "drush php:script web/modules/custom/symbolon/tests/spid-saml-check/casi.php"
ddev exec "CASO=26 drush php:script web/modules/custom/symbolon/tests/spid-saml-check/casi.php"
ddev exec "drush php:script web/modules/custom/symbolon/tests/spid-saml-check/extra.php"
```

### CIE

Le stesse prove sugli indirizzi della CIE, con `SISTEMA=cie`. Il gestore di
prova va messo in `cie.prova_metadata` (impostazioni, CIE → Avanzate) e la CIE
accesa. Il caso 71 (Format di Issuer mancante nell'Assertion) per la CIE è
accettato, come previsto. `extra.php` prova anche che una risposta mandata
all'indirizzo dell'altro sistema venga rifiutata.

```bash
ddev exec "SISTEMA=cie drush php:script web/modules/custom/symbolon/tests/spid-saml-check/casi.php"
ddev exec "SISTEMA=cie drush php:script web/modules/custom/symbolon/tests/spid-saml-check/extra.php"
```

Ogni accesso di prova azzera il limite di tentativi e scrive righe nella
tracciatura: alla fine `DELETE FROM symbolon_tracciatura`.

## spid-sp-test

Lo strumento di AgID è dentro lo stesso contenitore. Il suo gestore di prova
(`https://localhost:8443`) si aggiunge ai gestori di prova con
`spid_sp_test --idp-metadata`. Le risposte si provano a gruppi di 25 (il
sito ammette 30 avvii l'ora), con la CA di DDEV nel contenitore:

```bash
docker cp "$(mkcert -CAROOT)/rootCA.pem" ddev-sviluppo-spid-saml-check:/tmp/ddev-ca.pem
docker exec ddev-sviluppo-spid-saml-check bash -lc 'cat /etc/ssl/certs/ca-certificates.crt /tmp/ddev-ca.pem > /tmp/ca.pem'
docker exec ddev-sviluppo-spid-saml-check bash -lc 'REQUESTS_CA_BUNDLE=/tmp/ca.pem spid_sp_test \
  --metadata-url https://sviluppo.ddev.site/symbolon/spid/metadata \
  --authn-url https://sviluppo.ddev.site/symbolon/spid/login/<chiave> --extra -tr -tn 1 2 3'
```

La chiave del gestore è quella mostrata da `drush symbolon:registro`.

Per la CIE: `--metadata-url …/symbolon/cie/metadata --authn-url …/symbolon/cie/login
--profile cie-sp-public`, con il gestore di spid-sp-test in `cie.prova_metadata`.
In questo profilo lo strumento toglie da sé le prove 70 e 71 e si ferma se non
le trova: vanno aggiunte a ogni gruppo (`-tn … 70 71`).
