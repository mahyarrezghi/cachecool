<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_requires_the_token_header(): void
    {
        config(['health.token' => 'secret']);

        $this->get('/health')->assertNotFound();
        $this->withHeader('X-Health-Token', 'wrong')->get('/health')->assertNotFound();
    }

    public function test_health_is_disabled_when_no_token_is_configured(): void
    {
        config(['health.token' => null]);

        $this->withHeader('X-Health-Token', 'anything')->get('/health')->assertNotFound();
    }

    public function test_health_with_the_token_reports_each_subsystem(): void
    {
        config(['health.token' => 'secret']);

        $this->withHeader('X-Health-Token', 'secret')
            ->get('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure([
                'status',
                'checks' => ['database', 'cache', 'storage', 'static_cache'],
            ]);
    }

    public function test_repeated_checks_are_served_from_cache(): void
    {
        config(['health.token' => 'secret']);

        $databaseChecks = 0;

        DB::listen(function ($query) use (&$databaseChecks) {
            if (str_contains($query->sql, 'select 1')) {
                $databaseChecks++;
            }
        });

        $this->withHeader('X-Health-Token', 'secret')->get('/health')->assertOk();
        $this->withHeader('X-Health-Token', 'secret')->get('/health')->assertOk();

        $this->assertSame(1, $databaseChecks);
    }
}
