# KESTREL ENGINE — Architettura della Pipeline & Manuale Operativo

Documento tecnico di riferimento per il funzionamento end-to-end del motore di Lead Discovery, OSINT Enrichment e Pipeline Commerciale B2B.

---

## 1. Topologia Infrastrutturale (Distributed Bare-Metal)

Il sistema opera su un'architettura distribuita locale progettata per zero costi API ricorrenti e massima privacy dei dati:

* **Nodo Gateway & Orchestrazione (Raspberry Pi 4 — 4GB RAM):** Ospita l'applicazione core (PHP 8.4 / Laravel 13), il database relazionale PostgreSQL, il broker delle code Redis e i demoni di background (`queue:work` e `telegram:poll`).
* **Nodo Inferenza AI (MacBook Apple Silicon M1):** Espone il server locale Ollama (`qwen2.5:7b`) sulla rete LAN per l'estrazione strutturata JSON, la pulizia semantica e la sintesi dei profili.
* **Canale Notifiche & Controllo Remoto (Telegram Bot API):** Invio di report sintetici e cliccabili al termine dei batch e degli arricchimenti.

---

## 2. Flussi di Discovery & Estrazione Dati

### A. Ricerca Singola (Target Diretto)
1. **Input:** L'utente inserisce il nome di un'azienda specifica (es. *"Ca' Scirocco Adria"*) selezionando **Ricerca Singola**.
2. **Creazione Record:** Il sistema crea immediatamente l'entità nella tabella `companies` con stato bozza e accoda `EnrichEntityJob` su Redis.
3. **Notifica:** Viene inviato un riepilogo compatto su Telegram con il link alla dashboard.

### B. Ricerca Massiva Web (Discovery Territoriale 3 / 5 / 10)
1. **Traduzione Semantica:** `MassiveSearchService` invia il prompt naturale (es. *"bar ad adria"*, *"pizzerie da asporto a Rovigo"*) a Ollama per estrarre `zona` e `settore`, applicando il limite scelto dal menu a tendina (`3`, `5` o `10`).
2. **Estrazione Geografica (`OverpassDiscoveryService`):**
   * Geocodifica il centro del comune tramite Nominatim.
   * Applica filtri OSM specifici per sotto-categoria (es. `["amenity"~"cafe|bar|pub"]` per i bar, `["cuisine"~"pizza",i]` per le pizzerie, `["shop"="hairdresser"]` per i parrucchieri) entro un raggio comunale (`8.5 km`), escludendo tag dismessi (`disused:*`, `abandoned:*`).
3. **Accodamento Batch:** Crea i record deduplicati nel DB, registra il log nella **Cronologia Ricerche & Job AI** e accoda un `EnrichEntityJob` silenzioso per ogni azienda scoperta.

---

## 3. Pipeline Sequenziale di Arricchimento a 2 Stadi

Per evitare falsi positivi e omonimie, l'arricchimento segue una catena rigida in due fasi:

### Stadio 1 — Arricchimento Azienda (`EntityEnrichmentService`)
1. **Pulizia HTML Reale (`cleanHtmlToText`):** Prima di qualsiasi elaborazione o estrazione testuale, rimuove preventivamente tutti i tag `<script>`, `<style>`, `<svg>`, `<noscript>`, `<nav>` e `<header>` insieme al loro contenuto, normalizzando gli spazi multipli ed evitando concatenazioni di HTML grezzo.
2. **Scraping Deterministico & Filtro Anti-Courtesy / Parked Page:**
   * Interroga il sito ufficiale dell'azienda; se rileva firme di pagine parcheggiate o hosting in costruzione (es. `"website hosting by"`, `"dominio registrato"`, `"under construction"`, `"courtesy page"`, `"sito in manutenzione"`, `"register.it"`, `"aruba.it"`, `"si company"`) o se il testo pulito contiene meno di 40 parole, il sito viene marchiato come non attivo/parcheggiato (bloccando l'estrazione di contatti o P.IVA da quella pagina per evitare contatti di web agency) e viene segnalato esplicitamente nel contesto Ollama.
   * In caso contrario, estrae dati strutturati e footer.
3. **Ottimizzazione SERP & Deep-Fetch Selettivo delle Directory Italiane:**
   * **Ricerca Web Multi-Motore ad Alta Efficienza:** Interroga prioritariamente Yahoo Search. Il fallback su DuckDuckGo HTML viene eseguito unicamente se Yahoo restituisce meno di 3 URL validi.
   * **Deep-Fetch Selettivo di Portali Dati:** Dagli URL raccolti, individua fino a 2 URL reali appartenenti a portali e registri italiani (`ufficiocamerale.it`, `reportaziende.it`, `fatturatoitalia.it`, `registroimprese.it`, `paginegialle.it`), ne scarica la pagina con timeout breve (6s) e aggiunge il testo pulito (max 3000 caratteri ciascuno) al contesto prima dell'inferenza Ollama.
4. **Estrazione & Validazione Rigorosa:**
   * **Partita IVA:** Estratta con priorità dal sito ufficiale (se attivo) e validata matematicamente tramite algoritmo **Luhn italiano** (11 cifre).
   * **Contatti Aziendali:** Estrazione via Regex di `PEC`, `Email generica` (scartando domini di agenzie/portali terzi) e `Telefono` (solo prefissi fissi `0...` o mobili `3...` da 9-10 cifre).
   * **Indirizzo & GPS:** Validazione anti-falso (scarto civici fittizi) e preservazione delle coordinate reali Overpass.
5. **Audit Sicurezza Email & DNS (`EmailSecurityAuditService`):** Verifica nativa dei record `MX`, `SPF` e `DMARC` sul dominio aziendale per generare un gancio commerciale tecnico.
6. **Calcolo Gap Score & Auto-Proposta Deal:**
   * Valuta 3 assi (`Presenza Web`, `Social & Directory`, `Digitalizzazione & Sicurezza`).
   * Se il `Gap Score >= 35` e l'azienda mostra segnali di attività reale, genera automaticamente una proposta commerciale (`Deal`) nello stato `proposed`.

### Stadio 2 — Estrazione Decision Maker & Arricchimento Contatto (`PersonEnrichmentService`)
1. **Scoperta Referente:** `EntityEnrichmentService` interroga la P.IVA esatta sui portali camerali (cercando anche il pattern italiano *"di [Nome] [Cognome]"*) e scansiona le pagine `/chi-siamo` e `/contatti` del sito ufficiale.
2. **Creazione in Rubrica & Auto-Dispatch:** Se viene individuata una persona fisica reale (Titolare, Amministratore, Chef, Fondatore), viene creata nella tabella `contacts`, collegata all'azienda come `Decision Maker` e `Referente Principale`, e viene accodato in automatico `EnrichEntityJob` sul contatto.
3. **Regola dell'Ancora Geografica/Aziendale:** `PersonEnrichmentService` opera con regole completamente separate rispetto alle aziende:
   * Scarta qualsiasi profilo social (`LinkedIn /in/`, `Instagram`, `Facebook`) o pagina web che non contenga contemporaneamente il **cognome** della persona e almeno un'**ancora territoriale/aziendale** (nome azienda, comune o provincia).
   * Estrae `email_personale` solo se nominativa (escludendo `info@`, `booking@`, `pec@`) e `cellulare_diretto` solo se mobile italiano reale (`3xx`).

---

## 4. Mappa dell'Interfaccia, Schede e Call-to-Action (CTA)

Ogni vista condivide l'header unificato **`KESTREL ENGINE`** con i contatori KPI in tempo reale (`Bozze Campo`, `Proposti`, `Approvati`, `Vinti`) e la navigazione contestuale tra **Dashboard**, **Rubrica** e **Aziende**.

### 1. Dashboard Principale (`/`)
* **Live Bare-Metal & Services Status:** Telemetria aggiornata ogni 5 secondi su temperatura CPU, carico core, RAM, disco e spie LED dei 7 servizi (`Apache`, `PHP`, `Postgres`, `Redis`, `Ollama M1`, `Queue Worker`, `Telegram Poll`).
* **Job Monitor & Auto-Refresh:** Mostra i job in coda su Redis e i job completati; al completamento dell'ultimo job (`queue_size === 0`), aggiorna automaticamente la vista.
* **Barra Comandi & Motore Discovery AI:**
  * *CTA `Esegui AI` (Ricerca Singola):* Crea e arricchisce una singola azienda target.
  * *CTA `Esegui AI` (Ricerca Massiva Web + Selettore `3 / 5 / 10`):* Avvia la discovery territoriale Overpass e accoda il batch di arricchimento.
* **Accordion Cronologia Ricerche & Job AI:** Storico espandibile delle ricerche eseguite con conteggio `Trovati` e `Proposti` e link diretti alle schede.
* **Target Proposti in Attesa di Approvazione (1-Click):**
  * *CTA `Approva` (Verde):* Promuove il deal allo stage `audited`, genera i documenti/artefatti commerciali e prepara il pacchetto cliente.
  * *CTA `Scarta` (Rosso):* Elimina la proposta dalla coda di approvazione.
* **Ultime 5 Aziende Analizzate:** Panoramica rapida degli ultimi target con P.IVA, referente, settore/nicchia, comune, indirizzo, Gap Score e *CTA `Apri Scheda`*.

### 2. Archivio Completo Aziende (`/companies`)
* **Filtri Multi-Criterio:** Ricerca testuale (ragione sociale, P.IVA, via), filtro per comune, settore e fascia di Gap Score (`Target Oro >= 60`, `Medio 30-59`, `Ottimizzato < 30`).
* **Tabella Anagrafica:** Elenco paginato con badge dei canali web/social attivi e *CTA `Apri Scheda`*.

### 3. Scheda Dettaglio Azienda (`/companies/{id}`)
* **Header Anagrafica & Audit:** Mostra ragione sociale, P.IVA, PEC, indirizzo, telefono, email, badge social, **Executive Brief Commerciale** e **Audit Sicurezza Email & DNS** (`MX`, `SPF`, `DMARC` + gancio commerciale).
  * *CTA `Arricchisci Dati Online`:* Forza un nuovo ciclo completo di scraping e verifica OSINT sull'azienda.
* **Colonna `Contatti`:** Gestisce i referenti collegati all'azienda e il selettore del destinatario primario per le comunicazioni.
  * *CTA `+ Nuovo`:* Apre la modale per creare e collegare un nuovo contatto.
  * *CTA `Esistente`:* Collega all'azienda un contatto già presente in Rubrica.
  * *CTA `Imposta`:* Designa il referente principale destinatario della proposta.
* **Colonna `Trattative`:** Storico delle opportunità commerciali sull'azienda.
  * *CTA `+ Nuova`:* Apre il form inline per creare una nuova trattativa con valore, pacchetto e modalità di pagamento.
  * *CTA `Approva deal (1-Click)`:* Approva una trattativa in stato `proposed`.
* **Colonna `Artefatti & Documenti`:** Elenco dei file generati (audit HTML/PDF, proposte commerciali).
  * *CTA `Genera`:* Avvia la generazione immediata degli artefatti documentali per l'azienda.
* **Social & Media Intelligence:** Card ordinate per numero di follower e ricchezza metadati (`Facebook`, `Instagram`, `TripAdvisor`, `Booking`, ecc.).
* **Localizzazione Geografica:** Mappa statica centrata sulle coordinate GPS dell'attività con *CTA `Apri su Google Maps`*.

### 4. Rubrica Contatti B2B (`/contacts`)
* **Asset Indipendente:** Elenco centralizzato delle persone fisiche (titolari, chef, amministratori, decision maker) slegate dal singolo record aziendale ma collegate tramite pivot storico.
* **CTA `Crea Nuovo Contatto`:** Apre il form manuale per inserire un contatto e collegarlo opzionalmente a un'azienda esistente.
* **CTA `Arricchisci` (su singolo contatto):** Avvia `PersonEnrichmentService` con filtro di ancoraggio territoriale per verificare profili LinkedIn, email nominative e note di carriera.

---

## 5. Endpoint API Interni & Telemetria

* `GET /api/system/live` — Restituisce in JSON telemetria hardware RPi4, stato dei nodi esterni, stato dei 7 servizi di sistema, dimensione coda Redis (`queue_size`) e contatore job completati (`jobs_completed`).
* `POST /api/nodes/telemetry` — Endpoint protetto da token per ricevere la telemetria dai nodi remoti della rete (MacBook M1, RPi4-8GB, NAS).

---

## 6. Flusso di Esportazione e Importazione CSV Aziende

* **`GET /companies/export-csv` (`companies.export.csv`):**
  * Rispetta i filtri attivi in anagrafica (`q`, `comune`, `settore`, `gap`).
  * Genera un flusso CSV UTF-8 con BOM (`\xEF\xBB\xBF`) e separatore `;`.
  * Colonne incluse: `id`, `ragione_sociale`, `forma_giuridica`, `p_iva`, `settore`, `nicchia_merceologica`, `indirizzo`, `sito_web`, `email_generica`, `pec`, `codice_sdi`, `telefono_centralino`, `stima_addetti`, `instagram`, `facebook`, `linkedin`, `whatsapp`, `referente_nome`, `referente_cognome`, `referente_ruolo`, `referente_email`, `referente_cellulare`, `note_campo`.
* **`POST /companies/import-csv` (`companies.import.csv`):**
  * Elabora il file CSV caricato tramite modale UI.
  * **Logica Upsert:** Cerca l'azienda prima per ID, poi per Partita IVA (`p_iva`), poi per dominio del sito web normalizzato.
  * **Protezione Dati Esistenti:** Non sovrascrive mai un campo non vuoto nel database con una cella vuota del CSV.
  * **Integrazione Contatti:** Se sono presenti `referente_nome` e `referente_cognome`, crea o aggiorna il contatto (`Contact`) e lo collega all'azienda come `Decision Maker` primario (`is_primary = true`, `is_decision_maker = true`).
  * Restituisce un riepilogo dettagliato in sessione (creati, aggiornati, scartati).
