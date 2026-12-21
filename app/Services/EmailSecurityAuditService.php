<?php

namespace App\Services;

class EmailSecurityAuditService
{
    protected array $freeWebmails = [
        'gmail.com',
        'libero.it',
        'virgilio.it',
        'alice.it',
        'tiscali.it',
        'outlook.com',
        'hotmail.it',
        'hotmail.com',
        'yahoo.it',
        'yahoo.com',
        'tin.it',
        'fastwebnet.it',
        'icloud.com',
        'live.it',
        'msn.com',
    ];

    /**
     * Audit email or domain security, DNS records (MX, SPF, DMARC), and free webmail usage.
     */
    public function audit(?string $emailOrDomain): array
    {
        if (empty($emailOrDomain)) {
            return [
                'domain' => null,
                'is_free_webmail' => false,
                'mx_records' => [],
                'mx_present' => false,
                'spf_present' => false,
                'dmarc_present' => false,
                'vulnerabilities' => ['Nessun indirizzo email o dominio specificato per l’audit di sicurezza.'],
                'commercial_hook' => 'Configurazione iniziale mancante di email e dominio aziendale.',
            ];
        }

        $domain = $emailOrDomain;
        if (str_contains($emailOrDomain, '@')) {
            $parts = explode('@', $emailOrDomain);
            $domain = strtolower(trim(end($parts)));
        } else {
            $domain = strtolower(trim($emailOrDomain));
        }

        $isFreeWebmail = in_array($domain, $this->freeWebmails, true);

        // DNS checks
        $mxRecords = [];
        $mxPresent = false;
        $spfPresent = false;
        $dmarcPresent = false;
        $vulnerabilities = [];

        try {
            $mxRecords = @dns_get_record($domain, DNS_MX) ?: [];
            $mxPresent = !empty($mxRecords);
        } catch (\Throwable $e) {
            // DNS lookup failed
        }

        try {
            $txtRecords = @dns_get_record($domain, DNS_TXT) ?: [];
            foreach ($txtRecords as $rec) {
                $txt = $rec['txt'] ?? $rec['entries'][0] ?? '';
                if (str_contains(strtolower($txt), 'v=spf1')) {
                    $spfPresent = true;
                    break;
                }
            }
        } catch (\Throwable $e) {
            // TXT lookup failed
        }

        try {
            $dmarcRecords = @dns_get_record('_dmarc.' . $domain, DNS_TXT) ?: [];
            foreach ($dmarcRecords as $rec) {
                $txt = $rec['txt'] ?? $rec['entries'][0] ?? '';
                if (str_contains(strtolower($txt), 'v=dmarc1') || str_contains(strtolower($txt), 'p=')) {
                    $dmarcPresent = true;
                    break;
                }
            }
        } catch (\Throwable $e) {
            // DMARC lookup failed
        }

        // Evaluate vulnerabilities
        if ($isFreeWebmail) {
            $vulnerabilities[] = "Utilizzo di webmail gratuita ({$domain}) anziché un dominio aziendale proprietario (riduce autorevolezza e professionalità agli occhi dei clienti).";
        }
        if (!$mxPresent) {
            $vulnerabilities[] = "Nessun record MX DNS valido rilevato per il dominio {$domain}.";
        }
        if (!$spfPresent) {
            $vulnerabilities[] = "Record SPF (Sender Policy Framework) assente: alto rischio di spoofing e mancata consegna delle email aziendali.";
        }
        if (!$dmarcPresent) {
            $vulnerabilities[] = "Record DMARC assente: nessun monitoraggio o protezione contro il phishing a nome del brand aziendale.";
        }

        if (empty($vulnerabilities)) {
            $vulnerabilities[] = "Configurazione DNS e sicurezza email ottimale.";
        }

        // Determine commercial hook
        $commercialHook = "";
        if ($isFreeWebmail) {
            $commercialHook = "Migrazione da webmail a casella email professionale su dominio proprietario con configurazione SPF/DMARC inclusa.";
        } elseif (!$spfPresent || !$dmarcPresent) {
            $commercialHook = "Rafforzamento sicurezza email aziendale con implementazione record SPF, DKIM e DMARC per prevenire finte email e problemi di spam.";
        } else {
            $commercialHook = "Ottimizzazione deliverability email e marketing automation B2B.";
        }

        return [
            'domain' => $domain,
            'is_free_webmail' => $isFreeWebmail,
            'mx_records' => $mxRecords,
            'mx_present' => $mxPresent,
            'spf_present' => $spfPresent,
            'dmarc_present' => $dmarcPresent,
            'vulnerabilities' => $vulnerabilities,
            'commercial_hook' => $commercialHook,
        ];
    }
}
