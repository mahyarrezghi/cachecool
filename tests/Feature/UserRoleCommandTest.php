<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_command_promotes_and_demotes_users(): void
    {
        $user = User::factory()->create(['role' => 'client']);

        $this->artisan('users:role', ['email' => $user->email])
            ->assertSuccessful();

        $this->assertSame('admin', $user->fresh()->role);

        $this->artisan('users:role', ['email' => $user->email, 'role' => 'client'])
            ->assertSuccessful();

        $this->assertSame('client', $user->fresh()->role);
    }

    public function test_the_command_rejects_invalid_input(): void
    {
        $user = User::factory()->create(['role' => 'client']);

        $this->artisan('users:role', ['email' => $user->email, 'role' => 'owner'])
            ->assertFailed();

        $this->artisan('users:role', ['email' => 'missing@example.com'])
            ->assertFailed();

        $this->assertSame('client', $user->fresh()->role);
    }
}
