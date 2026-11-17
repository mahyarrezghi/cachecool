<?php

namespace App\Http\Controllers;

use App\Support\CronTokens;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class CronController extends Controller
{
    public function __invoke(string $token): Response
    {
        $task = CronTokens::taskForToken($token);
        $command = $task ? config('cron.tasks.'.$task.'.command') : null;

        abort_unless(is_string($command) && $command !== '', 404);

        try {
            $exitCode = Artisan::call($command);
            $output = trim(Artisan::output());
        } catch (\Throwable $e) {
            Log::error('Cron task failed', [
                'task' => $task,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            return $this->text('Cron task failed.', 500);
        }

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
