# KESTREL — Motore di Ricerca Business & Algoritmo Score

## 1. Obiettivo del Motore
Il motore di ricerca B2B di KESTREL non è uno scraper rigido su singola fonte: è un **raccoglitore totale multi-canale** che, partendo da una query in linguaggio naturale (es. *"ristoranti a Rovigo"*, *"parrucchieri ad Adria"*) o da una **Partita IVA / Ragione Sociale**, interroga il web, raccoglie ogni traccia digitale pubblica del business e salva tutto in un **contenitore unico strutturato** su PostgreSQL (`jsonb` + `pgvector`).

> **Nota lessicale:** Nel sistema non si usa mai la classificazione ATECO. Si parla esclusivamente di **business / aziende**, settore/attività e **Partita IVA**.

---

## 2. Il Contenitore Dati Unico (`company_intelligence` / Snapshot & Raw Data)
Ogni ricerca e successivo audit popola un contenitore dati strutturato e storicizzato collegato all'azienda, suddiviso in 5 aree:

### A. Presenza Google & Directory
- Scheda Google Business: esistenza, stato rivendicazione, numero totale recensioni, voto medio, presenza foto recenti, orari dichiarati, telefono e indirizzo esatto (`lat`/`lng` reali via geocoding).
- Directory e portali verticali: PagineGialle, dati pubblici Registro Imprese (P.IVA, stato attività, anno fondazione), TripAdvisor, TheFork, Booking, Trustpilot.

### B. Analisi Sito Web (Audit Tecnico)
- Esistenza dominio proprietario vs solo pagine social/directory.
- HTTP status, validità certificato SSL/HTTPS, data scadenza SSL.
- Tempi di risposta (`load_time_ms`) e compatibilità mobile (meta viewport / responsive).
- Presenza di call-to-action dirette (WhatsApp, moduli contatto, prenotazione online, tracking/pixel).

### C. Ecosistema Social Completo
- Scansione di tutti i canali social possibili: **Instagram, Facebook, TikTok, LinkedIn, YouTube**.
- Per ogni canale rilevato: URL profilo, stato attività (attivo vs abbandonato da > 6 mesi), metriche pubbliche (follower, frequenza pubblicazione).

### D. Caccia a Email & Contatti Diretti (Decision Maker)
- Estrazione di ogni indirizzo email trovato sul sito web, nelle bio dei profili social, sulle directory o tramite pattern di dominio (`info@`, `amministrazione@`, `nome@`, PEC pubblica).
- Ricerca incrociata sul nome del titolare/intestatario per popolare e arricchire la rubrica `contacts` (cellulare diretto, email personale, profilo LinkedIn) collegandolo all'azienda come `is_decision_maker`.

### E. Indicizzazione Semantica (`pgvector`)
- Tutto il testo raccolto (riassunto attività, servizi, estratti recensioni, bio social) viene convertito in embedding tramite Ollama su Mac M1 e salvato in `pgvector` per ricerche semantiche incrociate nel database.

---

## 3. Algoritmo degli Score (2 Assi + Incrocio Automatico)

L'algoritmo valuta ogni business su **due assi indipendenti** che alimentano sia la classificazione automatica sia i grafici storici in fondo alla scheda azienda.

### Asse 1: Gap Digitale (`0` -> `100` punti)
Misura quanto il business è scoperto o carente digitalmente (più alto è il punteggio, maggiore è l'urgenza di intervento):
- **+35 pt:** Assenza totale di sito web proprietario (presente solo su Google o social).
- **+20 pt:** Sito web presente ma irraggiungibile, senza HTTPS/SSL valido o non ottimizzato per smartphone.
- **+15 pt:** Canali social assenti o fermi da oltre 6 mesi.
- **+15 pt:** Nessun canale di conversione/contatto rapido online (solo telefono fisso o nessun form/WhatsApp).
- **+15 pt:** Scheda Google Business incompleta, senza foto recenti o senza gestione recensioni.

**Classificazione Stato Reale:**
- `0 – 25 pt` → `Ottimizzato 100%`
- `26 – 60 pt` → `Migliorabile`
- `61 – 100 pt` → `Assente / Scarsissimo`

### Asse 2: Potenziale Economico / Scala (`Alto Potenziale` vs `Basso Potenziale / Scartato`)
Misura la capacità di spesa e la solidità reale del business per evitare target fuori budget:
- **Segnali Positivi (+):** Volume elevato di recensioni recenti (flusso clienti attivo), P.IVA attiva e storicizzata, presenza su più portali/sedi, tipologia di business ad alto margine o ricorrenza (ristorazione, ricettivo, artigiani/impiantisti, studi professionali/medici, manifattura locale).
- **Segnali Negativi / Esclusione (-):** Attività cessata o in liquidazione, zero recensioni e zero segnali di attività recente, enti no-profit senza budget (`is_nonprofit = true`).

### Matrice di Incrocio Automatico (Pipeline)
1. **Gap Alto/Medio (`>= 40`) + Alto Potenziale** → **Target Oro**: crea automaticamente il `Deal` in stato `proposed` calibrando la fascia (Vetrina, Custom o Gestionale ERP) e lo porta in dashboard per l'approvazione 1-click.
2. **Gap Basso (`< 40`) + Alto Potenziale** → **Target Upsell**: azienda già digitalizzata ma aggredibile per automazioni, SEO avanzata o gestionale/ERP.
3. **Basso Potenziale** → **Scartato**: archiviato nel contenitore dati senza intasare i Target Proposti.

---

## 4. Integrazione UI & Notifiche
- **Notifica Telegram Push:** Al termine di ogni batch di ricerca o singolo audit, il job invia un messaggio privato al bot Telegram con riepilogo dati trovati, Gap Score, Potenziale e link/ID scheda.
- **Grafici in Scheda Azienda:** I dati storici degli snapshot e l'evoluzione degli score alimentano i grafici Chart.js e la mappa Leaflet posizionati in fondo alla scheda azienda.
