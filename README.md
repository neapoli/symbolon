# Sýmbolon

Sýmbolon (dal greco «contrassegno»: l'oggetto spezzato in due le cui metà, combaciando, provavano chi eri) fa accedere il **personale della scuola** al sito con **SPID** e **CIE**.

La persona viene riconosciuta dal **codice fiscale**, l'unico dato che SPID e CIE danno sempre: entra solo chi ha già un account con quel codice. **Il modulo non crea mai account nuovi.**

Funziona con Drupal 10.3 e successivi, 11 e 12. Ogni scuola aderisce da sé, come fornitore di servizi: a SPID presso AgID, a CIE presso il Ministero dell'Interno, con il proprio codice IPA.

I passaggi per aderire, anche per una scuola che ha già SPID con microspid, sono in [ADESIONE.md](ADESIONE.md).

## Codice fiscale

Si usa il campo **Codice fiscale** dell'utente (`field_codice_fiscale`), creato da Chrístes, di cui Sýmbolon è un sottomodulo di fatto: lo stesso dato che usano Entýpa e Psiphos. Sýmbolon non aggiunge campi suoi.

Nel campo il codice si scrive **senza prefisso**, solo le 16 lettere e cifre. SPID e CIE lo mandano nella forma eIDAS `TINIT-RSSMRA85T10A562S`: all'accesso il prefisso `TINIT-`, se c'è, si toglie e il resto si confronta in maiuscolo (`CodiciFiscali::normalizza()`). Un prefisso di un altro Paese (`TINDE-`, `TINFR-` …) fa rifiutare l'accesso. Se il codice manca o compare in più di un account, l'accesso viene rifiutato.

Il controllo del formato e del carattere di controllo (omocodie comprese) è nel vincolo `SymbolonCodiceFiscale`.

### Controllo dei codici attuali

Prima di attivare l'accesso conviene vedere quali account non potrebbero entrare. La segreteria lo fa da **Persone → Codici fiscali** (`/admin/people/codici-fiscali`, permesso *Amministrare gli utenti*): la pagina mostra il riepilogo e gli account da correggere, ciascuno con il collegamento «Modifica» che, dopo il salvataggio, riporta all'elenco. Gli account senza codice si mostrano a richiesta.

Lo stesso controllo da terminale:

```bash
drush symbolon:verifica-codici                    # elenca gli account da correggere
drush symbolon:verifica-codici --senza-mancanti   # solo codici sbagliati o doppi
drush symbolon:verifica-codici --format=csv > codici.csv
```

Il comando non cambia nulla. Segnala i codici che mancano, quelli scritti male, quelli con l'ultimo carattere che non torna e quelli uguali a quelli di un altro account (confronto in maiuscolo e senza spazi), con i totali. L'elenco contiene codici fiscali: il file CSV va trattato come dato personale e cancellato dopo l'uso.

### Controllo al salvataggio

Con Sýmbolon attivo, il campo del codice fiscale dell'utente (di Chrístes) accetta solo un codice **valido** (16 caratteri nella forma giusta, anche con omocodia, e ultimo carattere corretto) e **non già scritto in un altro account**. Se nella scheda dell'utente il codice è sbagliato o doppio, il salvataggio si ferma con un messaggio che indica l'errore o l'account che ha già quel codice.

Il controllo vale per i moduli (la scheda dell'utente); i salvataggi fatti dal codice, come le importazioni, in Drupal non passano dalla validazione: per quelli resta la pagina *Codici fiscali*. Prima di installare Sýmbolon in un sito conviene guardare quella pagina e correggere gli account segnalati, altrimenti l'errore comparirà alla prima modifica di quegli account.

## SPID: certificato e metadata

Impostazioni in *Configurazione → Persone → Sýmbolon*, sezione SPID:

- **Indirizzi**: «Sýmbolon» (`/symbolon/spid/metadata`, `/symbolon/spid/acs`, `/symbolon/spid/logout`) per le scuole che aderiscono da zero; «compatibili con microspid» (`/microspid_metadata`, `/microspid_acs`, `/microspid_logout`) per le scuole già accreditate con microspid, che così non cambiano i metadata registrati presso AgID.
- **entityID**: vuoto per le scuole nuove (diventa l'indirizzo dei metadata); per una scuola già accreditata va copiato **identico** dai metadata registrati (con microspid: `drush cget microspid.settings entityid` sul vecchio sito).
- **Attributi richiesti**: per le scuole nuove solo il codice fiscale, l'unico che Sýmbolon usa. Per una scuola già accreditata gli stessi dei metadata registrati, con lo stesso indice e lo stesso nome del servizio (sezione «Servizio nei metadata»). Gli altri dati ricevuti non vengono salvati.

**Certificato e chiave** stanno nella cartella privata del sito, `private://symbolon/cert`, con i nomi `spid-sp.crt` e `spid-sp.pem` (gli stessi di microspid). Si copiano sul server: la chiave non si carica dal browser e non passa da email o chat. Per una scuola che arriva da microspid sono i due file di `private://microspid/cert` del vecchio sito. La pagina delle impostazioni mostra solo i dati pubblici del certificato, la scadenza, se è conforme all'Avviso SPID n. 29 e se la chiave è quella giusta.

I **metadata firmati** sono all'indirizzo scelto. I gestori SPID non li leggono dal sito ma dal registro di AgID: servono per l'adesione e devono coincidere con quelli registrati in entityID, certificato e indirizzi.

Serve la libreria `robrichards/xmlseclibs` (`composer require robrichards/xmlseclibs`): il modulo è un clone git, quindi il suo `composer.json` la indica solo tra i `suggest`. Il rapporto di stato di Drupal segnala se manca.

### Creare il certificato (scuole che aderiscono da zero)

Nella sezione «Certificato» delle impostazioni, quando nella cartella non ci sono né certificato né chiave, compare «Crea il certificato»; oppure:

```bash
drush --uri=https://www.scuola.edu.it symbolon:certificato --prova   # mostra i dati
drush --uri=https://www.scuola.edu.it symbolon:certificato --anni=10
```

- Crea sul server una chiave RSA 3072 (permessi 600, non si mostra) e un certificato autofirmato secondo l'Avviso SPID n. 29, come il generatore ufficiale di AgID (`spid-compliant-certificates`): SubjectDN con commonName e organizationName (nome della scuola), organizationIdentifier `PA:IT-<codice IPA>`, uri (l'entityID), countryName `IT`, localityName (comune della sede); policy AgIDroot, agIDcert e cert_SP_Pub; keyUsage critico digitalSignature e nonRepudiation; SHA-256.
- I dati vengono dalle impostazioni **salvate**; l'entityID dall'indirizzo da cui si visita la pagina (con Drush: `--uri`), che deve essere quello definitivo del sito.
- Non sovrascrive mai un certificato o una chiave che ci sono già. Per sostituirli bisogna togliere a mano i due file dal server, e poi aggiornare i metadata presso AgID.
- Provato con il validatore di `spid-compliant-certificates` (46 controlli superati) e con spid-sp-test sui metadata (94 controlli superati).
- Una scuola che arriva da microspid non lo crea: copia i suoi due file.

## SPID: pulsante e richiesta di accesso

- **Gestori di identità**: l'elenco viene dal registro di AgID (`https://registry.spid.gov.it/metadata/idp/spid-entities-idps.xml`) e si accetta **solo con la firma di AgID**, riconosciuta dall'impronta del suo certificato scritta nel codice (`RegistroIdp::IMPRONTE_AGID`; il certificato attuale scade nel 2034). Il cron lo aggiorna una volta al giorno; se non riesce resta l'elenco precedente. Si aggiorna anche dalle impostazioni («Aggiorna ora l'elenco») o con `drush symbolon:registro`. Da qui vengono gli indirizzi dei gestori e i certificati con cui si verificheranno le risposte.
- **Pulsante «Entra con SPID»**: quello ufficiale (`assets/spid-sp-access-button`, v.1.11, licenza EUPL 1.2), nella pagina di accesso sopra nome utente e password, solo con l'accesso SPID attivo. I gestori compaiono in ordine casuale, come chiedono le regole.
- **Richiesta**: `/symbolon/spid/login/{gestore}` crea la AuthnRequest firmata (livello scelto, indice del servizio, entityID) e la manda al gestore in HTTP-POST. Al massimo 30 tentativi l'ora per indirizzo IP.
- **Tracciatura**: ogni richiesta e ogni risposta va nella tabella `symbolon_tracciatura`, conservata 24 mesi come chiedono le Regole tecniche e poi cancellata dal cron. Contiene dati personali: non ha pagine. Un cookie casuale (`symbolon_spid`, `SameSite=None`, 15 minuti) lega la risposta al browser che ha fatto la richiesta.
- **Gestori di prova**: nelle impostazioni si possono indicare i file dei metadata di gestori di prova (ad esempio spid-saml-check), uno per riga. Compaiono nel pulsante con «(PROVA)» e vanno tolti sui siti in uso.

## SPID: risposta, accesso e uscita

- **Risposta** (`…/acs`): si accetta solo se risponde a una richiesta del sito fatta da meno di 15 minuti, mai usata, dallo stesso browser (cookie) e con lo stesso RelayState. Poi tutti i controlli delle Regole tecniche: Destination, Issuer, istanti, esito, una sola Assertion firmata dal gestore con un certificato del registro AgID, Subject, Conditions, Audience, livello almeno quello chiesto, solo gli attributi chiesti.
- **Firma**: deve essere figlia diretta dell'elemento letto, riferirsi al suo ID (unico nel documento) e coprire esattamente quell'elemento; algoritmi RSA-SHA2 ed Exclusive C14N, nessuna trasformazione XPath o XSLT, nessuna firma in altre posizioni, niente DTD. È la difesa dagli attacchi di «signature wrapping» (XSW).
- **Accesso**: il codice fiscale ricevuto (senza «TINIT-») deve essere quello di **un solo account attivo**; non si creano account. Se non corrisponde, la pagina d'errore invita a chiedere alla segreteria di controllare il codice fiscale. Per i codici di errore SPID (nr19–nr25) compare il messaggio previsto dalle Regole. Le pagine d'errore rispondono con il codice HTTP 403.
- **Uscita**: chi è entrato con SPID, quando esce dal sito, viene mandato al gestore con una LogoutRequest firmata; il gestore risponde a `…/logout`. Se è il gestore a chiedere l'uscita (LogoutRequest firmata), si chiudono le sessioni dell'account e si risponde con una LogoutResponse firmata.
- **Prove**: `tests/spid-saml-check/` riproduce i 108 casi di risposta del validatore AgID e alcuni attacchi in più (vedi il suo README). Con spid-sp-test di AgID: metadata e richiesta senza errori, risposte (compresi gli 8 attacchi XSW e quello XSLT) senza errori.

## CIE

L'accesso con la Carta d'Identità Elettronica usa SAML2 come SPID, con le stesse verifiche della risposta, la stessa tracciatura e lo stesso certificato; cambiano indirizzi, metadata e gestore.

- **Indirizzi** propri: `/symbolon/cie/metadata`, `/symbolon/cie/acs`, `/symbolon/cie/logout`; l'accesso parte da `/symbolon/cie/login`. L'entityID è l'indirizzo dei metadata CIE, salvo un valore nelle impostazioni.
- **Metadata** secondo lo schema del Ministero: contatto `administrative` con le estensioni `cie:` (Public, IPACode, Municipality, Province, Country) e `Company`; si chiede solo il codice fiscale. Per questo nei dati dell'ente c'è anche la **sigla della provincia**.
- **Gestore**: il server CIE del Ministero, in **produzione** o in **preproduzione** (per le prove di adesione). Indirizzi e certificato di firma sono scritti nel modulo (`RegistroIdp::CIE`), presi dai metadata pubblicati dal Ministero: il certificato scade nel 2038.
- **Differenza da SPID**: nell'Assertion il Format dell'Issuer può mancare, come prevede il profilo CIE di spid-sp-test (che salta le prove 70 e 71). Una risposta CIE mandata agli indirizzi SPID, o il contrario, viene rifiutata.
- **Pulsante**: «Entra con CIE» con la grafica ufficiale (`assets/cie-graphics`, da italia/cie-graphics), accanto a «Entra con SPID» sopra il form; si accende con *Mostra il pulsante «Entra con CIE»* e l'accesso generale attivo.
- **Adesione**: dal portale dei fornitori di servizi del Ministero dell'Interno, con l'indirizzo dei metadata CIE; prima in preproduzione, poi in produzione.
- **Prove**: spid-sp-test, profilo `cie-sp-public`: metadata e richiesta senza errori, risposte (compresi gli attacchi XSW) senza errori; i 108 casi del validatore e le prove in più di `tests/spid-saml-check/` anche con `SISTEMA=cie`.

## Stato

In sviluppo. Per ora ci sono:

- la pagina delle impostazioni (*Configurazione → Persone → Sýmbolon*), con i dati dell'ente, SPID e CIE;
- il permesso *Amministrare Sýmbolon*;
- il controllo del codice fiscale al salvataggio dell'utente (valido e unico);
- certificato (anche la sua creazione secondo l'Avviso SPID n. 29), indirizzi e metadata firmati di SPID;
- elenco dei gestori dal registro AgID con firma verificata, pulsante ufficiale «Entra con SPID», richiesta firmata e tracciatura per 24 mesi;
- verifica della risposta, accesso per codice fiscale e uscita SPID, provati con spid-saml-check e spid-sp-test;
- accesso e uscita con la CIE (SAML2), pulsante ufficiale «Entra con CIE», provati allo stesso modo;
- la pagina *Persone → Codici fiscali* e il comando `drush symbolon:verifica-codici`.

Seguiranno:

- l'adesione di una prima scuola a SPID e CIE e le prove con i gestori veri.
