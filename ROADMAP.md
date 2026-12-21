# KESTREL — Roadmap Operativa & Stato Lavori

## Completato & Verificato (Core v1)
- Infrastruttura isolata in `/var/www/kestrel` (fuori da `/var/www/html`, accesso via tunnel SSH).
- Database **PostgreSQL + `pgvector`** (`kestrel`) con schema a 3 poli + storico + documenti.
- Offload AI su MacBook Pro M1 via Ollama in LAN.
- Cattura rapida da strada via Bot Telegram (`telegram:poll` + rifinitura *Bozze Campo*).
- Worker asincroni su Redis (`queue:work redis`) e generazione artefatti post-approvazione 1-click (`audit-YYYY-MM.pdf`, `proposta-{fascia}.pdf`, `bozza-email.txt`).

---

## Task Prioritarie — Lunedì 21 Dicembre 2026

### 1. Notifiche Telegram a Fine Elaborazione
- Inviare automaticamente un messaggio Telegram privato ogni volta che termina un job di ricerca dati cliente o un audit (`RunCompanyAuditJob`), indicando nome business, Gap Score, Potenziale ed eventuali contatti/email trovati.

### 2. Riorganizzazione Layout Scheda Azienda (UI)
- Spostare **Localizzazione Geografica (Leaflet)** e **Storico Gap Score & Performance (Chart.js)** in fondo alla pagina (ultima sezione).
- Portare in primo piano nella parte alta della scheda: **Dati Raccolti (Contenitore Intelligence), Contatti & Decision Maker, Trattative (Deals) e Artefatti/Bozza Email**.

### 3. Fix Rapidi & Rifiniture
- **Geocoding Reale:** Calcolare `lat` e `lng` reali dall'indirizzo/comune del business (es. Rovigo e provincia) eliminando il fallback fisso su Milano.
- **Ottimizzazione Bozze Email:** Affinare il prompt Ollama affinché scriva sempre dal punto di vista del consulente verso il Decision Maker, senza segnaposto grezzi.
- **Propagazione Contatti:** Assicurare che cellulari ed email trovati durante la cattura Telegram o la ricerca web vengano sempre salvati nella rubrica `contacts`.

### 4. Sviluppo Motore di Ricerca Business & Algoritmo Score (vedi `SEARCH_ENGINE.md`)
- Implementare il servizio/job di ricerca multi-canale (Google, directory, sito web, social, email/contatti) con salvataggio nel contenitore unico (`jsonb` + `pgvector`).
- Implementare il calcolo automatico dei due assi (**Gap Digitale 0-100** + **Potenziale Economico**) con matrice di incrocio verso i `Deals` e collegamento ai grafici storici.

---

## Step Successivi (Post-v1)
- Deploy statico preview HTML/CSS/JS via `rsync` su `/preview/{token-univoco}/` con `noindex, nofollow`.
- Configurazione persistenza worker (`systemd` / Supervisor) e cron per snapshot periodici.
- Migrazione futura su Nodo 2 dedicato (Raspberry Pi 4) tramite dump PostgreSQL + copia directory.
