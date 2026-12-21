# KESTREL ENGINE — Motore Autonomo di Lead Discovery B2B, OSINT Enrichment & Pipeline Commerciale

[![English Version](https://shields.io)](./README.md)
[![Architettura Pipeline](https://shields.io)](./PIPELINE_ARCHITECTURE.md)
[![PHP](https://shields.io)](https://php.net)
[![Laravel](https://shields.io)](https://laravel.com)

**KESTREL ENGINE** è un sistema self-hosted e distribuito per la **Lead Discovery B2B**, l'**Arricchimento OSINT** e la gestione della **Pipeline Commerciale**, progettato per girare su infrastruttura locale bare-metal a **zero costi ricorrenti di API AI o scraping** e con regole deterministiche anti-invenzione.

> 📖 **Documentazione Tecnica Completa & Mappa UI:** Consulta [PIPELINE_ARCHITECTURE.md](./PIPELINE_ARCHITECTURE.md) per la spiegazione dettagliata della pipeline a 2 stadi, delle regole di validazione e delle Call-to-Action di ogni schermata.

---

## 🎯 Mission & Funzionalità Principali

Molte PMI e attività locali presentano siti web obsoleti, configurazioni email prive di autenticazione (`SPF`/`DMARC`) o una presenza social frammentata. KESTREL automatizza l'intero ciclo di intelligence pre-vendita:

1. **Discovery Territoriale & Ricerca Singola:**
   * **Ricerca Singola:** Analisi mirata e arricchimento immediato di una specifica azienda.
   * **Ricerca Massiva Web (selettore `3 / 5 / 10` aziende):** Interroga i mirror OpenStreetMap / Overpass API con filtri specifici per categoria (ristoranti, pizzerie, bar, parrucchieri, estetica, officine, hotel) entro i confini comunali, scartando attività dismesse o chiuse.
2. **Pipeline OSINT Deterministica a 2 Stadi (Zero Invenzioni):**
   * **Stadio 1 — Arricchimento Azienda (`EntityEnrichmentService`):** Scraping multi-sorgente, priorità al sito ufficiale, validazione matematica della **Partita IVA** (algoritmo Luhn), estrazione di `PEC`, contatti, social e **Audit Sicurezza Email & DNS** (`MX`, `SPF`, `DMARC`).
   * **Stadio 2 — Decision Maker & Rubrica Contatti (`PersonEnrichmentService`):** Interroga i registri camerali tramite P.IVA esatta e scansiona le pagine `/chi-siamo` per individuare titolari, amministratori o chef, salvandoli nella **Rubrica Contatti B2B** con regola di **ancoraggio geografico/aziendale obbligatorio** per evitare omonimie.
3. **Gap Score su 3 Assi & Proposte 1-Click:**
   * Valuta *Presenza Web*, *Social & Directory* e *Digitalizzazione & Sicurezza* calcolando un **Gap Score (0–100)**.
   * Genera automaticamente trattative calibrate (`Proposed`) per i target ad alto potenziale, pronte per l'**Approvazione 1-Click** e la generazione degli artefatti HTML/PDF.
4. **Osservabilità Live Bare-Metal & Notifiche Telegram:**
   * Pannello di telemetria hardware e servizi in tempo reale (temperatura CPU, carico core, RAM, disco e stato dei 7 servizi) con **auto-refresh automatico della dashboard** al termine dei job e riepiloghi compatti su Telegram.

---

## 🖥️ Architettura Distribuita Bare-Metal

* **Nodo Gateway & Orchestrazione (Raspberry Pi 4 — 4GB RAM):** Esegue PHP 8.4, Laravel 13, PostgreSQL, i worker delle code Redis e il demone Telegram.
* **Nodo Inferenza AI (MacBook Apple Silicon M1):** Esegue Ollama locale (`qwen2.5:7b`) su rete LAN per estrazione JSON strutturata e sintesi commerciale.
* **Interfaccia Web & Bot Telegram:** Pannello di controllo unificato + notifiche sintetiche sui risultati dei batch.

---

## 🚀 Avvio Rapido

```bash
git clone <url-tuo-repository> kestrel
cd kestrel
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Avvio dei worker in background:
```bash
nohup php artisan queue:work redis --tries=2 --timeout=300 > storage/logs/queue.log 2>&1 &
nohup php artisan telegram:poll > storage/logs/telegram.log 2>&1 &
```

---

## 🗺️ Roadmap

* [x] Discovery territoriale Overpass API per sotto-categoria (`3 / 5 / 10` aziende)
* [x] Pipeline OSINT deterministica a 2 stadi (Azienda → Referente) con validazione P.IVA Luhn e Audit DNS
* [x] Interfaccia unificata dark-mode (`Dashboard`, `Archivio Aziende`, `Rubrica Contatti`, `Scheda Dettaglio`) + Telemetria Bare-Metal
* [x] Accordion Cronologia Ricerche & Job AI con aggiornamento automatico della pagina
* [ ] Documentazione interattiva OpenAPI / Swagger (`/docs/api`) tramite Dedoc Scramble
* [ ] Sequenze di outreach multicanale automatizzate (SMTP / PEC / WhatsApp)
* [ ] Agenti di telemetria multi-nodo per server secondari LAN (ERP & NAS)
