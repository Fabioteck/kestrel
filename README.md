# KESTREL — Motore B2B di Lead Generation & Audit Tecnico

Kestrel è un sistema avanzato di lead generation B2B, audit tecnico-digitale dei siti web aziendali, scoring commerciale, generazione di proposte commerciali e gestione contatti, progettato per operare in ambiente isolato su server locale con supporto AI locale (Ollama su MacBook Pro M1).

## 🚀 Mission
1. **Cattura Rapida da Strada:** Inserimento rapido di prospect tramite bot Telegram o barra di comandi in linguaggio naturale.
2. **Audit Tecnico Automatico:** Analisi in tempo reale dello stato web aziendale (HTTP status, SSL valido, mobile-friendly, velocità di caricamento, rilevamento presenza canali social/booking/tripadvisor).
3. **Scoring & Gap Analysis:** Calcolo del Gap Score (da 0 a 100) e classificazione dello stato reale e del potenziale commerciale.
4. **Proposte Commerciali 1-Click:** Generazione automatica di deal, stima economica e predisposizione di materiali commerciali con approvazione umana e invio manuale via Gmail.

## 🛠️ Stack Tecnologico
- **Backend:** PHP 8.4 + Laravel 12.
- **Database:** PostgreSQL con estensione `pgvector` (database `kestrel`).
- **Queue / Caching:** Redis per gestione code e job asincroni (`RunCompanyAuditJob`).
- **AI Engine:** Ollama (modello `qwen2.5-coder:3b`) in LAN (MacBook Pro M1).
- **Frontend:** Blade Templates + Tailwind CSS, Chart.js, Leaflet (mappe).
- **Storage:** File system locale strutturato per artefatti di progetto.

## 💻 Comandi Manuali SSH (Eseguiti dall'Utente)

Poiché l'agente opera senza esecuzione autonoma di shell, lancia i seguenti comandi da terminale SSH nella cartella `/var/www/kestrel`:

### 1. Avvio Server di Sviluppo (Locale / Tunnel)
```bash
php artisan serve --host=0.0.0.0 --port=8000
```
*(Accessibile via tunnel SSH sulla porta 8000)*

### 2. Gestione Code (Worker Redis per Audit)
```bash
php artisan queue:work redis --tries=3
```

### 3. Polling Telegram / Scout Bot
```bash
php artisan telegram:poll
```

### 4. Migrazioni & Manutenzione DB
```bash
php artisan migrate
php artisan db:seed
```
