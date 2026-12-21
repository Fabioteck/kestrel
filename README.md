# KESTREL ENGINE — Autonomous B2B Lead Discovery, OSINT Enrichment & Sales Pipeline

[![Italian Version](https://shields.io)](./README.it.md)
[![Architecture](https://shields.io)](./PIPELINE_ARCHITECTURE.md)
[![PHP](https://shields.io)](https://php.net)
[![Laravel](https://shields.io)](https://laravel.com)

**KESTREL ENGINE** is a self-hosted, distributed B2B Lead Discovery, OSINT Enrichment, and Commercial Pipeline engine designed to run on bare-metal local infrastructure with **zero recurring AI/scraping API costs** and strict anti-hallucination verification rules.

> 📖 **Full Technical & UI Documentation:** See [PIPELINE_ARCHITECTURE.md](./PIPELINE_ARCHITECTURE.md) for the complete breakdown of the 2-stage enrichment pipeline, validation rules, and page-by-page Call-to-Actions.

---

## 🎯 Mission & Core Capabilities

Local SMBs often suffer from outdated websites, missing email authentication (`SPF`/`DMARC`), or unoptimized social presence. KESTREL automates the entire pre-sales intelligence cycle:

1. **Territorial & Single-Target Discovery:**
   * **Single Search:** Targeted lookup and instant enrichment of a specific company.
   * **Massive Web Discovery (`3 / 5 / 10` batch selector):** Queries OpenStreetMap / Overpass API mirrors with category-specific OSM filters (restaurants, pizzerias, bars, hairdressers, workshops, hotels) within municipal boundaries, filtering out closed/abandoned venues.
2. **2-Stage Anti-Hallucination OSINT Pipeline:**
   * **Stage 1 — Company Enrichment (`EntityEnrichmentService`):** Multi-source deterministic scraping, official website priority, Italian VAT (`Partita IVA`) Luhn checksum validation, `PEC` & contact extraction, and native DNS security audit (`MX`, `SPF`, `DMARC`).
   * **Stage 2 — Decision Maker & Contact Enrichment (`PersonEnrichmentService`):** Queries business registries by exact VAT number and scans official `/chi-siamo` pages to identify owners/CEOs/chefs, linking them into an independent B2B Contact Book (`Rubrica`) with mandatory geographic/company anchoring to prevent false-positive homonyms.
3. **3-Axis Digital Gap Scoring & 1-Click Proposals:**
   * Evaluates *Web Presence*, *Social & Directories*, and *Digitalization & Email Security* to compute a `0–100` **Gap Score**.
   * Automatically drafts calibrated commercial deals (`Proposed`) for high-gap targets, ready for **1-Click Approval** and HTML/PDF audit artifact generation.
4. **Live Bare-Metal Observability & Telegram Bot:**
   * Real-time hardware & service status panel (CPU temp, core load, RAM, disk, Apache, PHP, PostgreSQL, Redis, Ollama M1, Queue Worker, Telegram Polling) with automatic UI refresh upon job completion.

---

## 🖥️ Distributed Bare-Metal Architecture

* **Gateway & Orchestration Node (Raspberry Pi 4 — 4GB RAM):** Runs PHP 8.4, Laravel 13, PostgreSQL, Redis Queue Worker, and the Telegram polling daemon.
* **AI Inference Node (MacBook Apple Silicon M1):** Runs local Ollama (`qwen2.5:7b`) over LAN for structured JSON extraction and commercial brief synthesis.
* **Control & Notifications:** Interactive web dashboard + compact Telegram Bot notifications.

---

## 🚀 Quick Setup

```bash
git clone <your-repo-url> kestrel
cd kestrel
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Start the background workers:
```bash
nohup php artisan queue:work redis --tries=2 --timeout=300 > storage/logs/queue.log 2>&1 &
nohup php artisan telegram:poll > storage/logs/telegram.log 2>&1 &
```

---

## 🗺️ Roadmap

* [x] Category-specific Overpass API territorial discovery (`3 / 5 / 10` batch control)
* [x] 2-Stage deterministic OSINT enrichment (Company → Decision Maker) with Luhn VAT & DNS audit
* [x] Unified dark-mode UI (`Dashboard`, `Companies Archive`, `B2B Contact Book`, `Company Detail`) + Live Bare-Metal telemetry
* [x] Search & Job History accordion with automatic UI refresh
* [ ] Interactive OpenAPI / Swagger documentation (`/docs/api`) via Dedoc Scramble
* [ ] Automated multi-channel outreach sequences (SMTP / PEC / WhatsApp templates)
* [ ] Multi-node telemetry agents for secondary LAN servers (ERP & NAS)
