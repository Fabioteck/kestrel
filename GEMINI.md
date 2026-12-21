# GEMINI.md — KESTREL (Regole Operative per Gemini CLI)

## REGOLE OPERATIVE PERMANENTI

1. **Metodo obbligatorio in 3 Step (Audit -> Modifica -> Verifica):**
   - **Step 1 (Audit):** Leggi prima i file interessati per capire lo stato reale del codice, senza toccare nulla.
   - **Step 2 (Modifica):** Scrivi o aggiorna i file necessari.
   - **Step 3 (Verifica):** Controlla il risultato e chiedi conferma prima di passare allo step successivo.

2. **Cosa scrivi tu (Gemini CLI):**
   - Scrivi direttamente tutto il codice e i file di progetto: **migrazioni, modelli, controller, servizi, job, viste Blade, file `.env` / configurazioni, file `.md` di documentazione e diari di sessione**.

3. **Cosa eseguo io a mano (Zero Shell autonoma):**
   - **NON eseguire comandi bash/shell** (niente `php artisan`, `migrate`, `queue:work`, `telegram:poll`, `git`, `composer`, ecc.).
   - Quando serve lanciare un comando su SSH (es. migrazioni, verifica connessioni DB/Redis/Ollama, avvio worker, commit git), **scrivimelo chiaramente nel messaggio** così lo lancio io a mano da terminale.

4. **Vincoli di Infrastruttura:**
   - Progetto isolato in `/var/www/kestrel` (fuori da `/var/www/html`, nessuna esposizione pubblica, accesso solo via tunnel SSH).
   - Offload AI su MacBook Pro M1 via Ollama in LAN.
   - Zero server SMTP esterni (invio proposte 100% manuale da Gmail).
