# Aderire a SPID e CIE con Sýmbolon

Guida per la scuola che vuole far entrare il personale nel sito con SPID e CIE.
Ogni scuola aderisce da sé, come fornitore di servizi pubblico, con il proprio
codice IPA: a SPID presso AgID, alla CIE presso il Ministero dell'Interno. Le
due adesioni sono indipendenti: si possono fare insieme o una alla volta.

Ci sono due casi:

- **la scuola non ha né SPID né CIE**: si seguono le parti 1, 2, 3 e 4;
- **la scuola ha già SPID con microspid** (sito PASW) e non la CIE: parti 1, 5
  e 4.

Le procedure di AgID e del Ministero possono cambiare: prima di cominciare
controllate le pagine ufficiali in fondo (sono state lette il 24/12/2026).

## 1. Prima di cominciare

Servono:

- il **codice IPA** della scuola e la **PEC istituzionale** registrata in IPA
  (si leggono su indicepa.gov.it);
- il **dirigente scolastico**, legale rappresentante, con **firma digitale**:
  firma la convenzione SPID e il modulo di adesione CIE;
- un **referente amministrativo** (il dirigente o chi ne ha delega, ad esempio
  il DSGA), con SPID o CIE propri: per la CIE è lui che presenta la domanda sul
  portale del Ministero;
- un **referente tecnico**, anche esterno alla scuola, con SPID o CIE propri:
  prepara e prova la configurazione;
- il sito Ouitoulía in **https** sul suo dominio definitivo, con Sýmbolon
  installato e la cartella dei file privati configurata;
- il **codice fiscale** in tutti gli account del personale (pagina *Persone →
  Codici fiscali*, oppure `drush symbolon:verifica-codici`): chi non ha il
  codice nel proprio account non potrà entrare con SPID o CIE.

Il dominio conta: gli indirizzi dei metadata registrati presso AgID e il
Ministero contengono il dominio del sito. Se il sito cambierà dominio, conviene
aderire dopo il cambio.

## 2. Preparare Sýmbolon

In *Configurazione → Persone → Sýmbolon*:

1. **Dati dell'ente**: nome della scuola, codice IPA, comune della sede, sigla
   della provincia, email e telefono di contatto. Devono essere gli stessi
   dichiarati ad AgID e al Ministero.
2. **Certificato**: se la scuola non ne ha uno, si crea dalla sezione del
   certificato o con `drush symbolon:certificato`, nel formato richiesto da AgID
   (Avviso SPID n. 29). La chiave privata resta sul server: non si copia sul PC
   e non si manda a nessuno. Lo stesso certificato vale anche per la CIE.
3. **SPID**: indirizzi «Sýmbolon», livello 2, attributi solo codice fiscale.
4. **CIE**: gestore «Preproduzione» finché il Ministero non approva la
   produzione, livello 2.
5. Lasciare **spento** l'accesso con SPID e CIE.

Controllare che rispondano gli indirizzi dei metadata, che servono per le due
adesioni:

- SPID: `https://<dominio>/symbolon/spid/metadata`
- CIE: `https://<dominio>/symbolon/cie/metadata`

## 3. SPID (scuola che parte da zero)

L'adesione ha una parte tecnica (verifiche di AgID) e una amministrativa (la
convenzione). Si fa prima quella tecnica.

### 3.1 Prova con il validatore di AgID

1. Il referente tecnico prova i metadata e l'accesso con lo **SPID Validator**:
   online su https://demo.spid.gov.it oppure in locale con
   [spid-saml-check](https://github.com/italia/spid-saml-check) (vedi
   `tests/spid-saml-check/`). Si può chiedere il collaudo solo dopo aver
   superato il validatore.
2. Per il collaudo AgID vuole che nel pulsante «Entra con SPID» ci sia anche il
   proprio gestore di prova, `https://validator.spid.gov.it`. In Sýmbolon i
   gestori di prova si leggono da file: si scarica
   `https://validator.spid.gov.it/metadata.xml` nella cartella privata del
   sito, ad esempio `private-files/symbolon/validator-agid.xml`, e se ne scrive
   il percorso nelle impostazioni SPID («Gestori di prova: file dei metadata sul
   server»).
3. Si accende l'accesso SPID: il pulsante mostra i gestori veri e quello di
   prova. Gli altri gestori di prova (demo, spid-saml-check) vanno tolti: AgID
   non prende in carico le richieste che li hanno.

### 3.2 Richiesta di collaudo

Si manda un'**email ordinaria** (non PEC) da un indirizzo istituzionale a
**spid.tech@agid.gov.it** con:

- nome della scuola e codice IPA;
- indirizzo dei metadata SPID;
- se si tratta di metadata nuovi o di un aggiornamento (qui: nuovi);
- indirizzo della pagina con il pulsante collegato al validatore (la pagina di
  accesso del sito, `https://<dominio>/user/login`);
- contatto tecnico: nome, email, telefono;
- contatto amministrativo: nome, email, telefono.

AgID controlla metadata e accesso con SPID SAML Check. Se chiede modifiche, si
correggono e si ripete la verifica.

### 3.3 Convenzione

Dopo l'esito positivo, AgID manda al referente amministrativo un'email con la
**Convenzione per l'adesione delle Pubbliche Amministrazioni** a SPID.

1. Si compila in tutte le parti e la firma digitalmente il dirigente scolastico
   (legale rappresentante presente in IPA).
2. Si manda **entro 30 giorni** dall'email di AgID, **dalla PEC istituzionale
   registrata in IPA**, a **protocollo@pec.agid.gov.it**, con copia a
   spid.tech@agid.gov.it, insieme al file ODS di comunicazione dei servizi
   (`spid-comunicazioneservizi_pa.ods`, sulla pagina di AgID).
3. Oggetto: `00030 – Convenzione di adesione a SPID per SP pubblici - <Nome della scuola>`.

AgID restituisce la convenzione controfirmata e comunica i metadata ai gestori
SPID (ogni giorno lavorativo, di norma alle 18): di solito entro un giorno
lavorativo si può entrare.

### 3.4 Attivazione

1. Togliere il gestore di prova di AgID dalle impostazioni.
2. Accendere l'accesso SPID (accesso generale e «Mostra il pulsante "Entra con
   SPID"»).
3. Provare con la propria identità SPID: accesso, uscita dal sito (deve
   chiudere anche la sessione SPID).

Nota: la pagina di AgID indica, per i servizi che chiedono il livello 2 o 3,
anche l'adesione al nodo eIDAS (accesso con le identità degli altri Paesi
europei). Sýmbolon per ora non mostra eIDAS nel pulsante: se AgID lo chiede in
collaudo, va valutato in quel momento.

## 4. CIE

Si aderisce dal **Portale Federazione Entra con CIE** del Ministero
dell'Interno, https://federazione.servizicie.interno.gov.it. Le pubbliche
amministrazioni aderiscono senza condizioni particolari. Sýmbolon usa il
protocollo **SAML**.

### 4.1 Domanda di adesione (referente amministrativo)

1. Il referente amministrativo entra nel portale con la propria identità
   digitale e sceglie soggetto pubblico, finalità «fornitore di servizi».
2. Compila i dati della scuola (in parte arrivano dall'IPA), il contatto tecnico,
   il dirigente come soggetto con poteri di firma, il referente tecnico e la
   stima degli accessi giornalieri. Se serve, chiede il **kit di carte CIE di
   test** per le prove in preproduzione.
3. Scarica il **modulo di adesione** generato dal portale, lo fa firmare
   digitalmente al dirigente e lo ricarica; poi invia la domanda.

Il Ministero approva o respinge (con le motivazioni; dopo un rifiuto si
presenta una domanda nuova). L'approvazione è l'ingresso formale nella
federazione: non c'è una convenzione da mandare a parte.

### 4.2 Dati tecnici e prove (referente tecnico)

1. Dopo l'approvazione il referente amministrativo **abilita il referente
   tecnico** nel portale.
2. Il referente tecnico crea una **componente tecnica** SAML in
   **preproduzione**, con i metadata CIE della scuola
   (`https://<dominio>/symbolon/cie/metadata`; se il portale chiede il file, si
   scarica da quell'indirizzo). Il portale li verifica e, se tutto va bene,
   federa la componente e lo comunica per email.
3. In Sýmbolon: gestore CIE «Preproduzione», accesso generale acceso, «Mostra
   il pulsante "Entra con CIE"» acceso. Si prova l'accesso con una carta di
   test o con la propria CIE, come previsto dal Ministero per la
   preproduzione.
4. Superate le prove, il referente tecnico crea la componente tecnica di
   **produzione** con gli stessi metadata.
5. Federata la produzione: in Sýmbolon gestore CIE «Produzione», poi una prova
   con la propria CIE (accesso e uscita).

Assistenza: https://federazione.servizicie.interno.gov.it/contactUs e le FAQ del
portale.

## 5. Scuola che ha già SPID con microspid

La scuola è già accreditata presso AgID con i metadata di microspid (indirizzi
`/microspid_metadata`, `/microspid_acs`, `/microspid_logout`). Sýmbolon può
rispondere agli stessi indirizzi con gli stessi dati, così **non serve una
nuova adesione SPID**, purché i metadata restino uguali a quelli registrati.

### 5.1 Preparazione

1. Leggere i metadata registrati dal sito PASW (`https://<dominio>/microspid_metadata`)
   e annotare entityID, indirizzi, indice, attributi richiesti.
2. Copiare certificato e chiave di microspid **da server a server** nella
   cartella privata del sito Ouitoulía (`private-files/symbolon/cert`, chiave
   con permessi 600). La chiave non passa dal PC e non si manda a nessuno.
3. In Sýmbolon, SPID: indirizzi **«Compatibili con microspid»**, entityID
   **identico** a quello registrato, stesso indice, gli stessi attributi
   registrati (Sýmbolon usa solo il codice fiscale e non salva gli altri).
4. Confrontare i metadata di Sýmbolon con quelli registrati: devono coincidere
   in tutto, salvo firma e ID del documento.

### 5.2 Passaggio

Il passaggio si fa quando il sito Ouitoulía risponde sul **dominio registrato
presso AgID** (lo stesso del sito PASW):

1. spegnere microspid sul sito PASW;
2. accendere l'accesso SPID in Sýmbolon;
3. provare con la propria identità SPID: accesso e uscita.

Se invece cambiano il dominio o gli indirizzi, i metadata registrati non
valgono più: si mandano metadata aggiornati ad AgID (email a
spid.tech@agid.gov.it, «aggiornamento», come al punto 3.2). Un certificato di
microspid creato prima dell'Avviso n. 29 molto probabilmente andrà sostituito
con uno nel formato nuovo (parte 2, punto 2).

### 5.3 CIE

La CIE non c'era con microspid: si segue tutta la parte 4. Gli indirizzi CIE di
Sýmbolon sono nuovi (`/symbolon/cie/...`) e non toccano quelli SPID.

## 6. Dopo l'attivazione

- Avvisare il personale: si entra con «Entra con SPID» o «Entra con CIE» dalla
  pagina di accesso; nome utente e password restano validi.
- Chi non riesce a entrare vede un messaggio che lo invita a chiedere alla
  segreteria di controllare il codice fiscale del proprio account.
- I tentativi di accesso e uscita restano nella tracciatura per 24 mesi, come
  chiedono le regole SPID.
- Il certificato ha una scadenza: va rinnovato per tempo, e il rinnovo richiede
  di mandare metadata aggiornati ad AgID e al portale CIE.

## Fonti

- AgID, Diventa fornitore di servizi:
  https://www.spid.gov.it/cos-e-spid/diventa-fornitore-di-servizi/
- AgID, Procedura tecnica:
  https://www.spid.gov.it/cos-e-spid/diventa-fornitore-di-servizi/procedura-tecnica/
- AgID, Procedura amministrativa:
  https://www.spid.gov.it/cos-e-spid/diventa-fornitore-di-servizi/procedura-amministrativa/
- Ministero dell'Interno, Manuale operativo per gli erogatori di servizi
  (versione 3): https://federazione.servizicie.interno.gov.it/docs/cie-manuale-operativo-docs
- Regole tecniche CIE eID SAML:
  https://docs.italia.it/italia/cie/cie-eid-saml-docs/it/versione-corrente/federazione.html
