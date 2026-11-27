<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class DataExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_contains_account_data_and_uploaded_files(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $user = User::factory()->create(['name' => 'Export User']);
        $site = Site::factory()->for($user)->withPages()->create([
            'name' => 'Export Site',
            'slug' => 'export-site',
        ]);

        $site->submissions()->create([
            'page_path' => '/contact',
            'data' => ['name' => 'Jane', 'email' => 'jane@example.com'],
        ]);

        Storage::disk('public')->put('sites/'.$site->id.'/hero.jpg', 'image');

        $ticket = Ticket::factory()->for($user)->create(['subject' => 'Export ticket']);
        Storage::disk('local')->put('tickets/'.$ticket->id.'/note.txt', 'attachment');
        $ticket->attachments()->create([
            'user_id' => $user->id,
            'original_name' => 'note.txt',
            'path' => 'tickets/'.$ticket->id.'/note.txt',
            'mime_type' => 'text/plain',
            'size' => 10,
        ]);

        Invoice::factory()->create([
            'user_id' => $user->id,
            'plan_id' => Plan::query()->where('slug', 'free')->value('id'),
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'test.event',
            'metadata' => ['ok' => true],
        ]);

        $response = $this->actingAs($user)->get(route('profile.export'))->assertOk();
        $path = $response->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $this->assertNotFalse($zip->locateName('account.json'));
        $this->assertNotFalse($zip->locateName('sites.json'));
        $this->assertNotFalse($zip->locateName('tickets.json'));
        $this->assertNotFalse($zip->locateName('invoices.json'));
        $this->assertNotFalse($zip->locateName('activity.json'));
        $this->assertNotFalse($zip->locateName('files/sites/'.$site->id.'/hero.jpg'));
        $this->assertNotFalse($zip->locateName('files/tickets/'.$ticket->id.'/note.txt'));

        $account = json_decode((string) $zip->getFromName('account.json'), true);
        $sites = json_decode((string) $zip->getFromName('sites.json'), true);
        $tickets = json_decode((string) $zip->getFromName('tickets.json'), true);

        $this->assertSame('Export User', $account['name']);
        $this->assertArrayNotHasKey('password', $account);
        $this->assertArrayNotHasKey('remember_token', $account);
        $this->assertSame('Export Site', $sites[0]['name']);
        $this->assertSame('Jane', $sites[0]['form_submissions'][0]['data']['name']);
        $this->assertSame('Export ticket', $tickets[0]['subject']);

        $zip->close();
        @unlink($path);
    }

    public function test_export_does_not_include_another_users_data(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Site::factory()->for($other)->create(['name' => 'Other Site', 'slug' => 'other-site']);

        $response = $this->actingAs($user)->get(route('profile.export'))->assertOk();
        $path = $response->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $sites = json_decode((string) $zip->getFromName('sites.json'), true);

        $this->assertSame([], $sites);

        $zip->close();
        @unlink($path);
    }

    public function test_submissions_are_capped_per_site_with_a_note(): void
    {
        config(['privacy.export_max_submissions_per_site' => 2]);

        $user = User::factory()->create();
        $first = Site::factory()->for($user)->create(['name' => 'First', 'slug' => 'first']);
        $second = Site::factory()->for($user)->create(['name' => 'Second', 'slug' => 'second']);

        foreach (range(1, 3) as $number) {
            $first->submissions()->create([
                'page_path' => '/contact',
                'data' => ['message' => 'Message '.$number],
            ]);
        }

        $second->submissions()->create([
            'page_path' => '/contact',
            'data' => ['message' => 'Only one'],
        ]);

        $response = $this->actingAs($user)->get(route('profile.export'))->assertOk();
        $path = $response->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $sites = json_decode((string) $zip->getFromName('sites.json'), true, 512, JSON_THROW_ON_ERROR);

        $zip->close();
        @unlink($path);

        $this->assertCount(2, $sites);
        $this->assertCount(2, $sites[0]['form_submissions']);
        $this->assertTrue($sites[0]['form_submissions_truncated']);
        $this->assertSame(2, $sites[0]['form_submissions_limit']);
        $this->assertSame('Message 1', $sites[0]['form_submissions'][0]['data']['message']);

        $this->assertCount(1, $sites[1]['form_submissions']);
        $this->assertArrayNotHasKey('form_submissions_truncated', $sites[1]);
    }
}
