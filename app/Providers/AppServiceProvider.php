<?php

namespace App\Providers;

use App\Models\JobRun;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Queue::before(function (JobProcessing $event) {
            try {
                $payload = $event->job->payload();
                $uuid = $payload['uuid'] ?? $event->job->getJobId();
                $shortName = class_basename($payload['displayName'] ?? 'Job');
                $attempts = $event->job->attempts();

                $label = $shortName;
                $rawCmd = $payload['data']['command'] ?? '';
                if (preg_match('/"prompt";s:\d+:"([^"]+)"/', $rawCmd, $m)) {
                    $label = 'Query: "' . $m[1] . '"';
                } elseif (preg_match('/App\\\\Models\\\\Company.*?id";i:(\d+)/s', $rawCmd, $m)) {
                    $co = \App\Models\Company::find((int)$m[1]);
                    $label = $co ? "Azienda: {$co->ragione_sociale}" : "Azienda #{$m[1]}";
                } elseif (preg_match('/App\\\\Models\\\\Contact.*?id";i:(\d+)/s', $rawCmd, $m)) {
                    $ct = \App\Models\Contact::find((int)$m[1]);
                    $label = $ct ? "Contatto: {$ct->nome} {$ct->cognome}" : "Contatto #{$m[1]}";
                }

                $typeLabel = match ($shortName) {
                    'ExecuteMassiveSearchJob' => 'Discovery Massiva',
                    'EnrichEntityJob' => str_starts_with($label, 'Contatto:') ? 'Audit Contatto' : 'Audit Azienda',
                    default => $shortName,
                };

                JobRun::updateOrCreate(
                    ['job_uuid' => $uuid],
                    [
                        'job_type' => $typeLabel,
                        'target_label' => $label,
                        'status' => $attempts > 1 ? 'retried' : 'queued',
                        'attempts' => $attempts,
                        'started_at' => now(),
                    ]
                );
            } catch (\Throwable $e) {
                // silent telemetry
            }
        });

        Queue::after(function (JobProcessed $event) {
            try {
                $payload = $event->job->payload();
                $uuid = $payload['uuid'] ?? $event->job->getJobId();
                $run = JobRun::where('job_uuid', $uuid)->first();
                if ($run) {
                    $secs = $run->started_at ? max(1, (int)$run->started_at->diffInSeconds(now())) : null;
                    $run->update([
                        'status' => $run->attempts > 1 ? 'retried' : 'completed',
                        'finished_at' => now(),
                        'details' => $secs ? "Completato in {$secs}s" : 'Completato',
                    ]);
                }
            } catch (\Throwable $e) {
                // silent telemetry
            }
        });

        Queue::failing(function (JobFailed $event) {
            try {
                $payload = $event->job->payload();
                $uuid = $payload['uuid'] ?? $event->job->getJobId();
                JobRun::updateOrCreate(
                    ['job_uuid' => $uuid],
                    [
                        'job_type' => class_basename($payload['displayName'] ?? 'Job'),
                        'status' => 'failed',
                        'attempts' => $event->job->attempts(),
                        'finished_at' => now(),
                        'details' => mb_substr($event->exception->getMessage(), 0, 220),
                    ]
                );
            } catch (\Throwable $e) {
                // silent telemetry
            }
        });
    }
}
