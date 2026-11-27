<?php

namespace App\Jobs;

use App\Models\SiteCopyGeneration;
use App\Services\Sites\CopyGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

class GenerateSiteCopy implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $generationId) {}

    /**
     * @return list<WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('site-copy-'.$this->generationId))->dontRelease(),
        ];
    }

    public function handle(CopyGenerator $generator): void
    {
        $generation = SiteCopyGeneration::find($this->generationId);

        if (! $generation) {
            return;
        }

        $generator->run($generation);
    }

    public function failed(?\Throwable $e): void
    {
        $generation = SiteCopyGeneration::find($this->generationId);

        if (! $generation || ! $generation->isRunning()) {
            return;
        }

        Log::error('Website copy job failed', [
            'generation' => $this->generationId,
            'error' => $e?->getMessage(),
        ]);

        $generation->update([
            'status' => SiteCopyGeneration::STATUS_FAILED,
            'error' => mb_substr((string) $e?->getMessage(), 0, 1000),
        ]);
    }
}
