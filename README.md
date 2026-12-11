# Sýmbolon

Sýmbolon (dal greco «contrassegno»: l'oggetto spezzato in due le cui metà, combaciando, provavano chi eri) fa accedere il **personale della scuola** al sito con **SPID** e **CIE**.

La persona viene riconosciuta dal **codice fiscale**, l'unico dato che SPID e CIE danno sempre: entra solo chi ha già un account con quel codice. **Il modulo non crea mai account nuovi.**

Funziona con Drupal 10.3 e successivi, 11 e 12. Ogni scuola aderisce da sé, come fornitore di servizi: a SPID presso AgID, a CIE presso il Ministero dell'Interno, con il proprio codice IPA.

## Codice fiscale

Si usa il campo **Codice fiscale** dell'utente (`field_codice_fiscale`), creato da Chrístes, di cui Sýmbolon è un sottomodulo di fatto: lo stesso dato che usano Entýpa e Psiphos. Sýmbolon non aggiunge campi suoi.

Il codice arriva da SPID nella forma `TINIT-RSSMRA85T10A562S` e da CIE senza prefisso: il prefisso si toglie e il resto si confronta in maiuscolo. Se il codice manca o compare in più di un account, l'accesso viene rifiutato.

Il controllo del formato e del carattere di controllo (omocodie comprese) è nel vincolo `SymbolonCodiceFiscale`.

### Controllo dei codici attuali

Prima di attivare l'accesso, e prima di rendere il campo unico e controllato, conviene vedere quali account non potrebbero entrare:

```bash
drush symbolon:verifica-codici                    # elenca gli account da correggere
drush symbolon:verifica-codici --senza-mancanti   # solo codici sbagliati o doppi
drush symbolon:verifica-codici --format=csv > codici.csv
```

Il comando non cambia nulla. Segnala i codici che mancano, quelli scritti male, quelli con l'ultimo carattere che non torna e quelli uguali a quelli di un altro account (confronto in maiuscolo e senza spazi), con i totali. L'elenco contiene codici fiscali: il file CSV va trattato come dato personale e cancellato dopo l'uso.

## Stato

In sviluppo. Per ora ci sono:

- la pagina delle impostazioni (*Configurazione → Persone → Sýmbolon*), con i dati dell'ente, SPID e CIE;
- il permesso *Amministrare Sýmbolon*;
- il vincolo di validazione del codice fiscale;
- il comando `drush symbolon:verifica-codici`.

Seguiranno:

- l'accesso SPID in SAML2, secondo le Regole tecniche e gli Avvisi AgID;
- l'accesso CIE;
- il registro delle autenticazioni, conservato 24 mesi;
- i pulsanti ufficiali.
