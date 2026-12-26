# KESTREL ENGINE — Architettura & Pipeline Operativa (OSINT, Discovery & Audit)

> **Versione:** 2.0 (Architettura Deterministica a 5 Stadi + AI Offload)  
> **Nodo Esecuzione:** Raspberry Pi 4 (4GB) • Laravel 13 / PHP 8.4 / PostgreSQL / Redis  
> **Nodo AI Offload:** MacBook M1 (`Ollama` / `qwen2.5-coder:3b`)  

---

## 1. Filosofia Progettuale: *Divide et Impera*

KESTREL separa rigorosamente il **calcolo deterministico** (geografia, CAP, prefissi telefonici, validazione P.IVA, deduplica, filtri anti-omonimia e governance domini) dalla **sintesi generativa AI** (estrazione semantica da testo già bonificato, sintesi commerciale e stima del gap digitale).

* **Zero AI per dati tabellari certi:** L'LLM non viene mai interrogato per indovinare coordinate GPS, CAP comunali, prefissi telefonici o tag cartografici.
* **Isolamento dei processi:** Tutte le operazioni lente (discovery territoriale, scraping OSINT, verifiche DNS, chiamate Ollama, notifiche Telegram) girano in background su coda **Redis** (`queue:work`) con tracciamento storico su tabella `job_runs`.

---

## 2. Flusso Operativo A — Ricerca Singola (`Single Entity Mode`)

Quando l'utente inserisce un comando puntuale (da Dashboard web o da Telegram), il flusso esegue i seguenti passaggi:

1. **Parsing Intento (`OllamaService::parseCommand`)**
   * Estrae `ragione_sociale`, `forma_giuridica`, `settore`, `nicchia_merceologica`, `comune`, `sito_web`, `referente`.
   * **Regola Anti-Placeholder:** Se il prompt contiene solo una categoria generica senza nome proprio (es. *"veterinari a Rovigo"*), il sistema imposta `ragione_sociale = null`.
2. **Auto-Redirect Intelligente (`DashboardController::executeCommand`)**
   * Se `ragione_sociale` risulta vuoto o corrisponde a un segnaposto, il sistema devia automaticamente la richiesta su `ExecuteMassiveSearchJob` (Ricerca Massiva) senza mai creare record fittizi.
   * Se la ragione sociale è valida, verifica l'eventuale presenza di duplicati e crea il record `Company` (con `ateco = null` finché non viene verificato un codice numerico reale).
3. **Accodamento OSINT (`EnrichEntityJob`)**
   * Dispatch immediato su Redis con flag `$isSingle = true`.
   * Al termine dell'arricchimento OSINT, se viene individuato un `sito_web` o un'email aziendale, accoda automaticamente `RunCompanyAuditJob` per il check tecnico HTTP/SSL e DNS (MX, SPF, DMARC).

---

## 3. Flusso Operativo B — Ricerca Massiva (`Massive Discovery Mode`)

Quando l'utente avvia una ricerca per settore e territorio (es. *"Pizzerie a Rovigo"*, *"Enoteche ad Adria"* con limite 3, 5 o 10):

1. **Traduzione Parametri (`MassiveSearchService::translatePromptToParameters`)**
   * Isola `settore`, `zona` e `limite` mantenendo anche il `$rawPrompt` originale dell'utente per il matching dei trigger atomici.
2. **Discovery Territoriale Primaria (`OverpassDiscoveryService::discover`)**
   * Risolve le coordinate del comune dallo **Stadio 1** (`comuni_italia.json`) e i tag cartografici dallo **Stadio 2** (`settori_italia.json`).
   * Interroga i mirror OpenStreetMap Overpass nel raggio urbano configurato (`4500m` default, editabile da `/settings`) scartando nodi dismessi (`disused:*`, `abandoned:*`) o appartenenti a comuni diversi da `$zona`.
3. **Fallback Web Mirato (Yahoo SERP + Directory)**
   * Attivato solo se Overpass restituisce risultati insufficienti per la categoria richiesta.
   * Decodifica i redirect `/RU=.../` di Yahoo, rimuove `<nav>`, `<header>`, `<footer>` e `<aside>` dall'HTML scaricato e passa all'estrattore LLM solo snippet coerenti con settore e comune esatto, applicando filtri duri contro nomi segnaposto.
4. **Deduplica & Fan-Out su Redis**
   * Verifica che l'azienda non esista già nel database (confronto normalizzato su `ragione_sociale` + `indirizzo`).
   * Crea le nuove schede `Company` e accoda un `EnrichEntityJob` indipendente per ciascuna, inviando notifiche live su Telegram con il contatore della coda residua.

---

## 4. I 5 Stadi Deterministici della Pipeline (`ItalianReferenceService` & `EntityEnrichmentService`)

Ogni record sottoposto ad arricchimento attraversa 5 stadi sequenziali prima di generare output commerciale:

### Stadio 1 — Anagrafica Territoriale Statica (`storage/app/comuni_italia.json`)
* Dataset completo dei **7.904 comuni italiani** (Regione, Provincia, Sigla, Codice ISTAT, Codice Catastale, array CAP ufficiali, prefissi telefonici provinciali e coordinate GPS del centro urbano).
* Risolve istantaneamente a costo zero (senza dipendere da API esterne rate-limited come Nominatim) il contesto geografico del target.

### Stadio 2 — Tassonomia Merceologica Atomica (`storage/app/settori_italia.json`)
* Classificazione strutturata su 3 livelli: **Macro-Settore -> Settore -> Micro-Categoria / ATECO**, estendibile anche da interfaccia web `/settings`.
* Separa nettamente attività contigue ma diverse (es. *Enoteche / Vendita Vino* `shop=wine` rispetto a *Bar / Somministrazione* `amenity=bar`; *Macellerie* rispetto a *Pescherie*; *Veterinari* rispetto a *Toelettatura*).
* Ogni nodo definisce:
  * `triggers`: parole chiave di attivazione dal prompt utente.
  * `osm_tags`: clausole cartografiche esatte per Overpass.
  * `include_keywords`: termini obbligatori per confermare l'appartenenza al settore.
  * `exclude_keywords`: termini escludenti per bloccare falsi positivi.

### Stadio 3 — Governance Fonti: Whitelist & Blacklist (`settings` DB)
Gestite su database PostgreSQL (con cache applicativa) ed editabili direttamente dal pannello **Impostazioni (`/settings`)**:
* **Blacklist Domini (`osint_blacklist`)**: aggregatori generici, portali comunali (`amministrazionicomunali.it`), directory con ID numerici fittizi (`openalacarte.com`, `coobiz.it`, `wherevi.com`), portali annunci/turismo fuori contesto. Qualsiasi URL in blacklist viene scartato **prima** della connessione HTTP e non può mai essere salvato come `sito_web`.
* **Whitelist Portali Dati (`osint_whitelist`)**: registri camerali e banche dati aziendali (`ufficiocamerale.it`, `informazione-aziende.it`, `fatturatoitalia.it`, `reportaziende.it`, `registroimprese.it`, `paginegialle.it`). Vengono interrogati e letti per estrarre **P.IVA, PEC, fatturato, ATECO e titolari**, ma **non vengono mai salvati come `sito_web` ufficiale** dell'azienda.

### Stadio 4 — Validazione Geografica, Telefonica & *Entity Match Gate*
Prima che qualsiasi dato estratto venga scritto sul record `Company` o passato all'AI:
1. **Validazione CAP & Provincia:** Ogni CAP rilevato nel testo viene confrontato contro i CAP ufficiali del comune/provincia risolti allo Stadio 1. Documenti con CAP di altre province vengono rifiutati.
2. **Validazione Prefisso Telefonico:** I numeri fissi sono accettati solo se iniziano con il prefisso locale della provincia target (es. `0425` / `0426` per Rovigo, `041` / `0421` per Venezia/Chioggia, `049` per Padova) oppure se sono cellulari italiani (`3xx`, 9–10 cifre).
3. **Salvaguardia GPS Haversine (`<= 15 km`):** Se l'azienda dispone già di coordinate cartografiche originali (da OpenStreetMap), eventuali nuove geocodifiche distanti più di 15 km dal municipio target vengono scartate automaticamente.
4. ***Entity Match Gate* Anti-Omonimia Intra-Comunale:** Risolve il problema dei cognomi molto diffusi nello stesso comune (es. *Lavanderia Todaro* vs *Idraulica Todaro* a Chioggia) verificando congiuntamente:
   * Presenza dei token distintivi della ragione sociale completa (non solo il cognome).
   * Presenza delle `include_keywords` del settore atomico e assenza delle `exclude_keywords`.
   * Coerenza del comune/provincia target nella stessa pagina.
5. **Sanitizzazione Contatti (Decision Maker):** Blocca toponimi stradali (`Corso`, `Via`, `Piazza`, `Mazzini`, ecc.), citazioni letterarie e segnaposto (`Nome Cognome`, `Mario Rossi`) impedendo la creazione di contatti spurii in rubrica.

### Stadio 5 — Sintesi AI & Audit Tecnico (`Ollama` + `CompanyAuditService`)
* **Sintesi Commerciale (`OllamaService`):** Riceve **solo** il testo già bonificato e superato allo Stadio 4, producendo un `descrizione_ai` sintetica e oggettiva.
* **Audit Sito & Sicurezza DNS (`CompanyAuditService`):** Esegue il check HTTP/HTTPS con User-Agent browser completo, verifica SSL, tempi di risposta, presence social e record DNS (`MX`, `SPF`, `DMARC`), calcolando lo storico su 3 assi (*Presenza & Sito Web*, *Social & Directory*, *Digitalizzazione & Conversione*).
* **Generazione Deal Selettiva:** Crea una proposta commerciale in stage `proposed` **solo** se l'azienda possiede dati reali verificati (sito web reale oppure telefono locale + coordinate valide).

---

## 5. Interfacce di Controllo (Web UI & Telegram Bot)

* **Dashboard Web (`/`):** Monitoraggio nodi bare-metal (auto-hide per nodi scollegati come NAS), barra comandi AI (Singola / Massiva), fisarmonica *Ultime 5 Aziende Analizzate*, *Storico Job Redis* e *Target Proposti*.
* **Impostazioni (`/settings`):** Pannello a fisarmonica per riavvio demoni (`telegram:poll`, `queue:work`), configurazione GitHub/Email API/Ollama/Telegram, editor **Whitelist & Blacklist** e gestione **Tassonomia Atomica**.
* **Telegram Control Center (`telegram:poll`):** Tastiera persistente con *Ricerca Singola*, *Ricerca Massiva*, *Schede Aziende*, *Audit & Proposte*, *Stato Sistema* e pannello live *Jobs* su Redis.

---

## 6. Evoluzione Architetturale (Fase 3 — Gatekeeper CIRA & `pgvector`)

* **Match Locale & Semantic Caching (`pgvector`):** Intercettazione pre-esecuzione sul Nodo A (Raspberry Pi 4) tramite indice composito B-Tree + vettori `embedding` su PostgreSQL per evitare chiamate ridondanti al Nodo B (MacBook M1).
* **Smorzamento Termodinamico & Sciame:** Valutazione dinamica di temperatura CPU e occupazione RAM del nodo prima dell'instradamento dei task asincroni.
* **Cache Snippet OSINT:** Memorizzazione temporanea delle pagine camerali e aziendali già bonificate per velocizzare i ri-audit.
