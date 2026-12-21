<?php

namespace App\Jobs;

use App\Services\MassiveSearchService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExecuteMassiveSearchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 2;

    public function __construct(public string $prompt, public int $limit = 5)
    {
    }

    public function handle(MassiveSearchService $massiveSearchService): void
    {
        Log::info('KESTREL ExecuteMassiveSearchJob starting', ['prompt' => $this->prompt]);

        $result = $massiveSearchService->search($this->prompt);

        Log::info('KESTREL ExecuteMassiveSearchJob completed', [
            'prompt' => $this->prompt,
            'created_count' => $result['created_count'] ?? 0,
        ]);

        try {
            \Illuminate\Support\Facades\Cache::increment('kestrel:stats:jobs_completed');
        } catch (\Throwable $e) {
            $val = (int) \Illuminate\Support\Facades\Cache::get('kestrel:stats:jobs_completed', 0) + 1;
            \Illuminate\Support\Facades\Cache::forever('kestrel:stats:jobs_completed', $val);
        }
    }
}
