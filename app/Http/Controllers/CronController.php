<?php

namespace App\Http\Controllers;

use App\Models\CronRun;
use App\Support\CronTokens;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class CronController extends Controller
{
    public function __invoke(Request $request, ?string $token = null): Response
    {
        $token = (string) ($request->header('X-Cron-Token') ?: $token);

        abort_if($token === '', 404);
        abort_if($request->isMethod('GET') && ! config('cron.allow_url_token'), 404);

        $task = CronTokens::taskForToken($token);
        $command = $task ? config('cron.tasks.'.$task.'.command') : null;

        abort_unless(is_string($command) && $command !== '', 404);

        $started = microtime(true);
        $run = CronRun::create([
            'task' => $task,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            $exitCode = Artisan::call($command);
            $output = trim(Artisan::output());
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'finished_at' => now(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error' => mb_substr($e->getMessage(), 0, 5000),
            ]);

            Log::error('Cron task failed', [
                'task' => $task,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            return $this->text('Cron task failed.', 500);
        }

        $run->update([
            'status' => $exitCode === 0 ? 'success' : 'failed',
            'finished_at' => now(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'output' => mb_substr($output, 0, 10000),
        ]);

        if ($exitCode !== 0) {
            Log::warning('Cron task exited with a non-zero code', [
                'task' => $task,
                'command' => $command,
                'exit_code' => $exitCode,
                'output' => $output,
            ]);
        }

        return $this->text($output !== '' ? $output : 'OK', $exitCode === 0 ? 200 : 500);
    }

    private function text(string $body, int $status): Response
    {
        return response($body, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
