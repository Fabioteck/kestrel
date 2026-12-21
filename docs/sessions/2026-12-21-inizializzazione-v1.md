# Diario di Sessione — Lunedì 21 Dicembre 2026 (Inizializzazione KESTREL v1)

## 🎯 Obiettivi della Sessione
Inizializzazione completa del progetto Kestrel in `/var/www/kestrel`, configurazione dell'architettura Laravel 12 con PostgreSQL e `pgvector`, implementazione del servizio di scout Telegram assistito da Ollama (MacBook Pro M1), job di audit asincrono via Redis, dashboard Blade con Tailwind, mappa Leaflet, grafici Chart.js, e sistema di approvazione deal 1-click.

## 🛠️ Attività Svolte & Codice Implementato
1. **Configurazione Base & Database:**
   - Struttura Laravel isolata in `/var/www/kestrel`.
   - Migrazioni database per `companies`, `company_snapshots`, `company_scores`, `contacts`, `company_contact`, `deals`, `company_documents`.
   - Configurazione del database PostgreSQL con estensione `pgvector` per la gestione di vettori e dati relazionali.

2. **Pipeline Ingest & AI:**
   - Sviluppo di `TelegramScoutService`: ricezione messaggi liberi da Telegram, interrogazione di Ollama (`qwen2.5-coder:3b` in LAN) con parsing JSON strutturato ed estrazione automatica di anagrafica, settore, nicchia e note.
   - Implementazione della barra comandi in dashboard per inserimento lead da linguaggio naturale.

3. **Audit Tecnico & Scoring:**
   - Sviluppo di `CompanyAuditService` e `RunCompanyAuditJob` su code Redis.
   - Controlli automatici su HTTP status, validità SSL, tag mobile viewport, tempi di caricamento (ms) e rilevamento social/booking/tripadvisor.
   - Algoritmo di Gap Score (0-100), determinazione dello stato reale (*Ottimizzato 100%* | *Migliorabile* | *Assente / Scarsissimo*) e potenziale commerciale.
   - Generazione automatica dei deal commerciali con regola di listino (< 1000 € una tantum, >= 1000 € pluriennale).

4. **Dashboard & UI:**
   - Realizzazione della dashboard principale e delle viste di dettaglio (`company-show.blade.php`, `dashboard.blade.php`) con tema Cyber-Tech / Dark, integrazione Leaflet per geolocalizzazione, Chart.js per metriche e pulsante di approvazione 1-click.

## 📋 Stato Attuale & Pronto per Domani
Il sistema core v1 è pienamente operativo e testato. Per la prossima sessione (motore di ricerca B2B per territorio e ATECO, geocoding reale e affinamento prompt email) la base tecnica è solida e strutturata.
