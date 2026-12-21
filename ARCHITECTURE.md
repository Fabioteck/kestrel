# KESTREL — Architettura di Sistema & Pipeline v1

## 1. Ingest da Strada & Motore di Ricerca Massivo Discovery
Kestrel supporta la cattura rapida di prospect sul campo e la ricerca massiva web:
- **Telegram Bot / Scout Service (`TelegramScoutService`):** Riceve messaggi testuali liberi tramite polling. Invia il testo a Ollama (es. su Mac M1 via LAN) con un prompt strutturato per estrarre in formato JSON: nome, cognome, azienda, forma giuridica, P.IVA, telefono, email, comune, settore, nicchia, stima addetti e note.
- **Barra Comandi & Motore Discovery Massivo (`MassiveSearchService` + `ExecuteMassiveSearchJob`):** Permette all'operatore di avviare ricerche massive multi-azienda in linguaggio naturale (es. *"Ristoranti a Rovigo"* o *"Parrucchieri ad Adria"*). Il servizio traduce il prompt tramite Ollama in parametri di ricerca, esegue ricerche web reali (Yahoo Search + DuckDuckGo HTML + directory pubbliche), estrae tramite Ollama solo le attività reali dai testi reali (Zero Invenzioni), crea le anagrafiche e accoda automaticamente `EnrichEntityJob` su Redis per ciascuna azienda scoperta, inviando un riepilogo Telegram a fine batch.

## 2. Schema Database (Modello Entità-Relazione)
Il database PostgreSQL (`kestrel` con estensione `pgvector`) gestisce il ciclo di vita del lead attraverso 8 tabelle principali:
1. **`companies`**: Anagrafica principale delle aziende (ragione sociale, forma giuridica, P.IVA, ATECO, settore, nicchia, indirizzo, telefono, email, stima addetti, sito web, riassunto).
2. **`company_snapshots`**: Storico dei controlli tecnici eseguiti (HTTP status, SSL valido, mobile-friendly, tempo di caricamento in ms, canali esterni rilevati, delta metriche).
3. **`company_scores`**: Punteggi e valutazioni commerciali calcolati (Gap Score 0-100, segnali di carenza, stato reale: *Ottimizzato 100%* | *Migliorabile* | *Assente / Scarsissimo*, potenziale: *Alto Potenziale* | *Basso Potenziale / Scartato*).
4. **`contacts`**: Rubrica delle persone fisiche (nome, cognome, email, cellulare, note, sorgente).
5. **`company_contact`**: Tabella pivot per associare più contatti a più aziende con ruoli specifici (es. Decision Maker, Titolare).
6. **`deals`**: Trattative commerciali generate dai punteggi di audit (stage, fascia proposta, valore stimato, modalità di pagamento: *una_tantum* o *pluriennale*).
7. **`company_documents`**: Documenti e allegati associati alle aziende.
8. **`users`**: Utenti del sistema di backoffice.

## 3. Audit Runner, Gate Umano & Filesystem
- **Job Asincrono (`RunCompanyAuditJob`):** Eseguito tramite code Redis, invoca `CompanyAuditService` per interrogare il sito web del prospect, misurare tempi di risposta, validità SSL, presenza tag viewport mobile e rilevamento di social/booking/tripadvisor.
- **Calcolo Gap Score & Deal:** In base alle carenze tecniche rilevate, calcola il Gap Score e, se il lead è ad alto potenziale, genera o aggiorna automaticamente il deal commerciale con stima economica e regola di listino (< 1000 € una tantum, >= 1000 € pluriennale).
- **Gate Umano & Artefatti:** L'operatore verifica i dati in dashboard ed esegue l'approvazione 1-click. Gli artefatti generati (audit report, proposte commerciali, materiali e allegati cliente) vengono salvati sul file system locale nella cartella strutturata:
  `storage/app/projects/{company_id}-{slug}/`
  - `01-audit/`
  - `02-proposte/`
  - `03-materiali/`
  - `04-allegati-cliente/`
