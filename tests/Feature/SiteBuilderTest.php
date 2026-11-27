<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\FormSubmission;
use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Sites\DnsResolver;
use App\Services\Sites\SiteContent;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\TemplateRepository;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\GrantsPaidPlan;
use Tests\Concerns\PostsTenantForms;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class SiteBuilderTest extends TestCase
{
    use GrantsPaidPlan, PostsTenantForms, RefreshDatabase;

    private function makeSite(User $user, array $attributes = []): Site
    {
        $this->ensurePaidPlan($user);

        return Site::factory()->for($user)->withPages()->create(array_merge([
            'name' => 'Demo Site',
            'slug' => 'demo',
            'contact_email' => 'owner@example.com',
            'contact_email_verified_at' => now(),
        ], $attributes));
    }

    public function test_demo_templates_are_discovered(): void
    {
        $templates = app(TemplateRepository::class)->all();

        $this->assertArrayHasKey('northwind', $templates);
        $this->assertArrayHasKey('bloom', $templates);
        $this->assertSame('/', $templates['northwind']['pages'][0]['path']);
        $this->assertNotEmpty($templates['northwind']['pages']);
    }

    public function test_sites_are_addressed_by_uuid_not_numeric_id(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $page = $site->pages()->where('path', '/')->firstOrFail();

        $this->assertNotNull($site->uuid);
        $this->assertSame('/sites/'.$site->uuid, parse_url(route('sites.show', $site), PHP_URL_PATH));

        $this->actingAs($user)->get('/sites/'.$site->uuid)->assertOk();
        $this->actingAs($user)->get('/sites/'.$site->id)->assertNotFound();
        $this->actingAs($user)->get('/sites/'.$site->uuid.'/editor/'.$page->id)->assertOk();
    }

    public function test_user_can_create_a_site_with_pages(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/sites', [
            'template' => 'northwind',
            'name' => 'Acme Consulting',
            'slug' => 'acme',
            'contact_email' => 'hello@acme.test',
        ]);

        $site = Site::where('slug', 'acme')->first();

        $this->assertNotNull($site);
        $this->assertSame($user->id, $site->user_id);
        $this->assertSame(4, $site->pages()->count());
        $response->assertRedirect(route('sites.editor', $site));
    }

    public function test_reserved_subdomain_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/sites', [
                'template' => 'northwind',
                'name' => 'Admin Site',
                'slug' => 'admin',
            ])
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseCount('sites', 0);
    }

    public function test_subdomain_taken_between_validation_and_save_is_reported(): void
    {
        $user = User::factory()->create();
        $taken = false;

        // Simulate the race: another request inserts the slug after validation
        // passed but before this request's insert.
        Event::listen('eloquent.creating: '.Site::class, function (Site $site) use ($user, &$taken) {
            if ($taken) {
                return;
            }

            $taken = true;

            DB::table('sites')->insert([
                'user_id' => $user->id,
                'name' => 'Race',
                'template_slug' => 'northwind',
                'slug' => $site->slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($user)
            ->post('/sites', [
                'template' => 'northwind',
                'name' => 'Acme Consulting',
                'slug' => 'acme',
            ])
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseMissing('sites', ['slug' => 'acme']);
    }

    public function test_concurrent_duplicate_name_is_reported(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        Event::listen('eloquent.creating: '.Site::class, function (Site $copy) use ($user) {
            DB::table('sites')->insert([
                'user_id' => $user->id,
                'name' => 'Race',
                'template_slug' => 'northwind',
                'slug' => $copy->slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->actingAs($user)
            ->post(route('sites.duplicate', $site))
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseCount('sites', 1);
    }

    public function test_existing_site_can_be_saved_after_its_subdomain_becomes_reserved(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, ['slug' => 'promo']);

        Settings::set('reserved_subdomains', json_encode(['promo']));

        $this->actingAs($user)
            ->patch(route('sites.update', $site), [
                'name' => 'Renamed Site',
                'slug' => 'promo',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Renamed Site', $site->fresh()->name);
    }

    public function test_existing_site_cannot_change_to_a_reserved_subdomain(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, ['slug' => 'demo']);

        Settings::set('reserved_subdomains', json_encode(['promo']));

        $this->actingAs($user)
            ->patch(route('sites.update', $site), [
                'name' => 'Demo Site',
                'slug' => 'promo',
            ])
            ->assertSessionHasErrors('slug');
    }

    public function test_site_renders_on_subdomain_with_rewritten_assets_and_links(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $response = $this->get('http://demo.'.Site::baseDomain().'/');

        $response->assertOk();
        $response->assertSee('Northwind', false);
        $response->assertSee('/template-assets/northwind/assets/css/style.css', false);
        $response->assertSee('href="/about"', false);
    }

    public function test_unknown_page_uses_template_404(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->get('http://demo.'.Site::baseDomain().'/does-not-exist')
            ->assertNotFound()
            ->assertSee('That page has moved on.');
    }

    public function test_editor_image_fields_resolve_template_asset_urls(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, ['template_slug' => 'relay']);
        $page = $site->pages()->where('path', '/')->firstOrFail();
        $content = app(SiteContent::class);

        $field = collect($content->fieldsFor($page))->first(
            fn (array $field) => $field['type'] === 'image'
                && str_contains($field['default']['src'], 'project-board.webp')
        );

        $this->assertNotNull($field);
        $this->assertSame(2160, $field['width']);
        $this->assertSame(697, $field['height']);
        $this->assertSame(
            '/template-assets/relay/assets/img/project-board.webp',
            $content->valuesFor($page)[$field['key']]['src']
        );

        $page->content = [$field['key'] => ['src' => 'assets/img/project-board.webp', 'alt' => 'Board preview']];
        $page->save();

        $this->assertSame(
            '/template-assets/relay/assets/img/project-board.webp',
            $content->valuesFor($page->fresh())[$field['key']]['src']
        );
    }

    public function test_editor_saves_values_and_syncs_shared_fields(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();
        $about = $site->pages()->where('path', '/about')->firstOrFail();

        $repository = app(TemplateRepository::class);
        $homeKeys = collect($repository->schema('northwind', 'index.html')['fields'])->pluck('key');
        $aboutKeys = collect($repository->schema('northwind', 'about.html')['fields'])->pluck('key');
        $sharedKey = $homeKeys->intersect($aboutKeys)->first();

        $this->actingAs($user)
            ->putJson(route('sites.pages.save', [$site, $home]), [
                'values' => [$sharedKey => 'Shared nav label'],
                'shared' => true,
            ])
            ->assertOk();

        $this->assertSame('Shared nav label', $home->fresh()->content[$sharedKey]);
        $this->assertSame('Shared nav label', $about->fresh()->content[$sharedKey]);
    }

    public function test_editor_saves_and_renders_template_colors(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user, ['slug' => 'colors-demo']);
        $home = $site->pages()->where('path', '/')->firstOrFail();

        $this->actingAs($user)
            ->get(route('sites.editor', [$site, $home]))
            ->assertOk()
            ->assertSee('Colors')
            ->assertSee('--accent', false);

        $this->actingAs($user)
            ->putJson(route('sites.pages.save', [$site, $home]), [
                'values' => [],
                'colors' => [
                    '--accent' => '#123456',
                    '--unknown' => '#abcdef',
                    '--muted' => 'not-a-color',
                ],
            ])
            ->assertOk();

        $colors = $site->fresh()->settings['colors'];

        $this->assertSame('#123456', $colors['--accent']);
        $this->assertArrayNotHasKey('--unknown', $colors);
        $this->assertArrayNotHasKey('--muted', $colors);

        $this->get('http://colors-demo.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertSee(':root{--accent:#123456;}', false);
    }

    public function test_editor_reset_color_removes_the_override(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();

        $site->update(['settings' => ['colors' => ['--accent' => '#123456']]]);

        $this->actingAs($user)
            ->putJson(route('sites.pages.save', [$site, $home]), [
                'values' => [],
                'colors' => ['--accent' => '#c1552d'],
            ])
            ->assertOk();

        $this->assertArrayNotHasKey('colors', $site->fresh()->settings ?? []);
    }

    public function test_editor_rejects_unsafe_link_schemes(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();

        $linkKey = collect(app(TemplateRepository::class)->schema('northwind', 'index.html')['fields'])
            ->firstWhere('type', 'link')['key'];

        foreach (["java\tscript:alert(1)", 'JaVaScRiPt:alert(1)', 'data:text/html,<b>x</b>', 'ftp://example.com'] as $payload) {
            $this->actingAs($user)
                ->putJson(route('sites.pages.save', [$site, $home]), ['values' => [$linkKey => $payload]])
                ->assertOk();

            $this->assertArrayNotHasKey($linkKey, $home->fresh()->content ?? []);
        }

        $this->actingAs($user)
            ->putJson(route('sites.pages.save', [$site, $home]), ['values' => [$linkKey => 'contact.html']])
            ->assertOk();

        $this->assertSame('contact.html', $home->fresh()->content[$linkKey]);
    }

    public function test_page_paths_cannot_collide_with_static_cache_index_or_trailing_slashes(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $about = $site->pages()->where('path', '/about')->firstOrFail();

        $this->actingAs($user)->patch(route('sites.pages.update', [$site, $about]), [
            'title' => 'About',
            'path' => '/index',
        ])->assertSessionHasErrors('path');

        $this->actingAs($user)->patch(route('sites.pages.update', [$site, $about]), [
            'title' => 'About',
            'path' => '/about/',
        ])->assertSessionHasErrors('path');

        $this->assertSame('/about', $about->fresh()->path);
    }

    public function test_editor_rejects_other_users(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = $this->makeSite($owner);
        $home = $site->pages()->first();

        $this->actingAs($intruder)->get(route('sites.editor', $site))->assertForbidden();
        $this->actingAs($intruder)->get(route('sites.preview', [$site, $home]))->assertForbidden();
    }

    public function test_custom_domain_requires_verification(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $site->update(['custom_domain' => 'acme.test']);

        $this->get('http://acme.test/')->assertStatus(503);

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->txt['_cachecool.acme.test'] = [$site->verificationToken()];
        $this->app->instance(DnsResolver::class, $dns);
        config(['sites.server_ip' => '203.0.113.10']);

        $this->actingAs($user)
            ->post(route('sites.domain.verify', $site))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertNotNull($site->fresh()->domain_verified_at);
        $this->assertSame('awaiting_tls', $site->fresh()->domain_status);
        $this->get('http://acme.test/')->assertOk();
    }

    public function test_custom_domain_verification_fails_without_a_domain_or_a_matching_token(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        config(['sites.server_ip' => '203.0.113.10']);

        $this->actingAs($user)
            ->post(route('sites.domain.verify', $site))
            ->assertSessionHasErrors('custom_domain');

        $site->update(['custom_domain' => 'acme.test']);

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->txt['_cachecool.acme.test'] = ['not-the-token'];
        $this->app->instance(DnsResolver::class, $dns);

        $this->actingAs($user)
            ->post(route('sites.domain.verify', $site))
            ->assertSessionHasErrors('custom_domain');

        $this->assertNull($site->fresh()->domain_verified_at);
    }

    public function test_custom_domain_can_be_verified_with_nameservers(): void
    {
        config([
            'sites.server_ip' => '203.0.113.10',
            'sites.nameservers' => ['ns1.example.com', 'ns2.example.com'],
        ]);

        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test']);

        $dns = new FakeDnsResolver;
        $dns->a['acme.test'] = ['203.0.113.10'];
        $dns->ns['acme.test'] = ['ns1.example.com', 'ns2.example.com'];
        $this->app->instance(DnsResolver::class, $dns);

        $this->actingAs($user)
            ->post(route('sites.domain.verify', $site))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($site->fresh()->domain_verified_at);
        $this->assertSame('ns', $site->fresh()->domain_verification_mode);
    }

    public function test_contact_form_submission_is_stored_and_emailed(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->postTenantForm('http://demo.'.Site::baseDomain().'/_cc/forms', [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'message' => 'Interested in your services.',
            '_cc_page' => '/contact',
        ])->assertRedirect('/contact?sent=1');

        $this->assertDatabaseHas('form_submissions', ['site_id' => $site->id, 'page_path' => '/contact']);
        Mail::assertQueued(ContactFormMail::class);
    }

    public function test_inbox_marks_messages_read_and_supports_search(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $first = $site->submissions()->create([
            'page_path' => '/contact',
            'data' => ['name' => 'Zoe Sender', 'message' => 'Need a quote'],
        ]);
        $site->submissions()->create([
            'page_path' => '/contact',
            'data' => ['name' => 'Bob Other', 'message' => 'Unrelated'],
        ]);

        $this->actingAs($user)
            ->get(route('sites.submissions.index', $site))
            ->assertOk()
            ->assertSee('Zoe Sender')
            ->assertSee('New');

        $this->assertNotNull($first->fresh()->read_at);

        $this->actingAs($user)
            ->get(route('sites.submissions.index', ['site' => $site, 'q' => 'Zoe']))
            ->assertOk()
            ->assertSee('Zoe Sender')
            ->assertDontSee('Bob Other');
    }

    public function test_honeypot_submissions_are_discarded(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->postTenantForm('http://demo.'.Site::baseDomain().'/_cc/forms', [
            'name' => 'Spam',
            '_cc_hp' => 'http://spam.example',
            '_cc_page' => '/contact',
        ]);

        $this->assertDatabaseCount('form_submissions', 0);
        Mail::assertNothingQueued();
    }

    public function test_page_seo_and_visibility_are_applied(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $home = $site->pages()->where('path', '/')->firstOrFail();
        $services = $site->pages()->where('path', '/services')->firstOrFail();

        $this->actingAs($user)
            ->put(route('sites.pages.seo', [$site, $home]), [
                'title' => 'Custom SEO title',
                'description' => 'A custom meta description.',
                'noindex' => '1',
            ])
            ->assertRedirect();

        $this->get('http://demo.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertSee('<title>Custom SEO title</title>', false)
            ->assertSee('name="description" content="A custom meta description."', false)
            ->assertSee('name="robots" content="noindex, nofollow"', false);

        $this->actingAs($user)
            ->patch(route('sites.pages.publish', $site), ['_cc_visibility' => '1'])
            ->assertRedirect();
        $this->get('http://demo.'.Site::baseDomain().'/services')->assertNotFound();
    }

    public function test_home_page_cannot_be_unpublished(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $services = $site->pages()->where('path', '/services')->firstOrFail();

        $this->actingAs($user)
            ->patch(route('sites.pages.publish', $site), [
                '_cc_visibility' => '1',
                'published_pages' => [$services->id],
            ])
            ->assertRedirect();

        $this->assertTrue($site->pages()->where('path', '/')->firstOrFail()->is_published);
        $this->assertTrue($services->fresh()->is_published);

        // Saving with no pages checked must still leave the home page online.
        $this->actingAs($user)
            ->patch(route('sites.pages.publish', $site), ['_cc_visibility' => '1'])
            ->assertRedirect();

        $this->assertTrue($site->pages()->where('path', '/')->firstOrFail()->is_published);
        $this->assertFalse($services->fresh()->is_published);
        $this->get('http://demo.'.Site::baseDomain().'/')->assertOk();
    }

    public function test_visibility_update_requires_an_explicit_submission(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $this->actingAs($user)
            ->patch(route('sites.pages.publish', $site), [])
            ->assertSessionHasErrors('_cc_visibility');

        $this->assertTrue($site->pages()->where('path', '/')->firstOrFail()->is_published);
    }

    public function test_pages_can_be_renamed_duplicated_and_deleted(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $about = $site->pages()->where('path', '/about')->firstOrFail();

        $this->actingAs($user)->patch(route('sites.pages.update', [$site, $about]), [
            'title' => 'Our story',
            'path' => '/our-story',
        ])->assertRedirect();

        $this->assertSame('/our-story', $about->fresh()->path);

        $this->actingAs($user)->patch(route('sites.pages.update', [$site, $about]), [
            'title' => 'Our story',
            'path' => '/services',
        ])->assertSessionHasErrors('path');

        $this->actingAs($user)->post(route('sites.pages.duplicate', [$site, $about]))->assertRedirect();
        $this->assertDatabaseHas('site_pages', ['site_id' => $site->id, 'path' => '/our-story-copy', 'is_published' => false]);

        $this->actingAs($user)->delete(route('sites.pages.destroy', [$site, $about]))->assertRedirect();
        $this->assertDatabaseMissing('site_pages', ['id' => $about->id]);

        $home = $site->pages()->where('path', '/')->firstOrFail();
        $this->actingAs($user)->delete(route('sites.pages.destroy', [$site, $home]))
            ->assertSessionHasErrors('page');
        $this->assertDatabaseHas('site_pages', ['id' => $home->id]);
    }

    public function test_a_website_can_be_duplicated(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->pages()->where('path', '/')->firstOrFail()->update([
            'content' => ['custom-key' => 'Custom headline'],
        ]);

        $this->actingAs($user)->post(route('sites.duplicate', $site))->assertRedirect();

        $copy = $user->sites()->where('slug', 'demo-copy')->firstOrFail();

        $this->assertSame($site->template_slug, $copy->template_slug);
        $this->assertSame($site->pages()->count(), $copy->pages()->count());
        $this->assertSame(
            'Custom headline',
            $copy->pages()->where('path', '/')->firstOrFail()->content['custom-key']
        );
    }

    public function test_duplicating_a_site_copies_its_settings_images(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        Storage::disk('public')->put('sites/'.$site->id.'/logo.png', 'logo-bytes');
        $site->forceFill([
            'settings' => array_merge($site->settings ?? [], ['logo' => '/storage/sites/'.$site->id.'/logo.png']),
        ])->save();

        $this->actingAs($user)->post(route('sites.duplicate', $site))->assertRedirect();

        $copy = $user->sites()->where('slug', 'demo-copy')->firstOrFail();

        $this->assertSame('/storage/sites/'.$copy->id.'/logo.png', $copy->settings['logo']);
        Storage::disk('public')->assertExists('sites/'.$copy->id.'/logo.png');
        $this->assertSame(10, (int) $copy->fresh()->bytes_used);

        $site->delete();

        Storage::disk('public')->assertMissing('sites/'.$site->id.'/logo.png');
        Storage::disk('public')->assertExists('sites/'.$copy->id.'/logo.png');
    }

    public function test_custom_domain_cannot_be_used_by_two_sites(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->makeSite($owner)->update(['custom_domain' => 'acme.test']);
        $site = $this->makeSite($other, ['slug' => 'other']);

        $this->actingAs($other)
            ->patch(route('sites.update', $site), [
                'name' => 'Other Site',
                'slug' => 'other',
                'custom_domain' => 'acme.test',
            ])
            ->assertSessionHasErrors('custom_domain');

        $this->assertNull($site->fresh()->custom_domain);
    }

    public function test_custom_domain_cannot_be_a_subdomain_of_another_sites_domain(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->makeSite($owner)->update(['custom_domain' => 'acme.test']);
        $site = $this->makeSite($other, ['slug' => 'other']);

        $this->actingAs($other)
            ->patch(route('sites.update', $site), [
                'name' => 'Other Site',
                'slug' => 'other',
                'custom_domain' => 'shop.acme.test',
            ])
            ->assertSessionHasErrors('custom_domain');

        $this->assertNull($site->fresh()->custom_domain);
    }

    public function test_public_suffix_cannot_be_used_as_custom_domain(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);

        foreach (['co.ir', 'co.uk', 'com'] as $suffix) {
            $this->actingAs($user)
                ->patch(route('sites.update', $site), [
                    'name' => 'Demo Site',
                    'slug' => 'demo',
                    'custom_domain' => $suffix,
                ])
                ->assertSessionHasErrors('custom_domain');
        }

        $this->assertNull($site->fresh()->custom_domain);
    }

    public function test_sibling_domains_under_a_public_suffix_are_allowed_but_subdomains_are_blocked(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();

        $this->makeSite($first)->update(['custom_domain' => 'site1.co.ir']);
        $site2 = $this->makeSite($second, ['slug' => 'site2']);
        $site3 = $this->makeSite($third, ['slug' => 'site3']);

        $this->actingAs($second)
            ->patch(route('sites.update', $site2), [
                'name' => 'Site Two',
                'slug' => 'site2',
                'custom_domain' => 'site2.co.ir',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('site2.co.ir', $site2->fresh()->custom_domain);

        $this->actingAs($third)
            ->patch(route('sites.update', $site3), [
                'name' => 'Site Three',
                'slug' => 'site3',
                'custom_domain' => 'shop.site1.co.ir',
            ])
            ->assertSessionHasErrors('custom_domain');
    }

    public function test_general_settings_do_not_clear_custom_domain(): void
    {
        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $site->update(['custom_domain' => 'acme.test']);

        $this->actingAs($user)
            ->patch(route('sites.update', $site), [
                'name' => 'Renamed Site',
                'slug' => 'demo',
                'contact_email' => 'new@example.com',
            ])
            ->assertRedirect();

        $site->refresh();
        $this->assertSame('acme.test', $site->custom_domain);
        $this->assertSame('Renamed Site', $site->name);
    }

    public function test_images_can_be_uploaded_to_a_site(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user);

        $response = $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
            'prefix' => 'hero',
        ]);

        $response->assertOk()->assertJsonStructure(['url']);

        $path = str_replace('/storage/', '', $response->json('url'));

        Storage::disk('public')->assertExists($path);
    }

    public function test_favicon_can_be_uploaded_and_rendered(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user, ['slug' => 'favicon-demo']);

        $this->actingAs($user)->patch(route('sites.update', $site), [
            'name' => $site->name,
            'slug' => $site->slug,
            'contact_email' => '',
            'favicon' => UploadedFile::fake()->image('favicon.png', 32, 32),
        ])->assertRedirect();

        $favicon = $site->fresh()->settings['favicon'];
        $this->assertNotEmpty($favicon);
        $this->assertStringContainsString('sites/'.$site->id, $favicon);

        $this->get('http://favicon-demo.'.Site::baseDomain().'/')
            ->assertOk()
            ->assertSee('rel="icon"', false);
    }

    public function test_uploads_are_rejected_once_the_site_quota_is_reached(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $site = $this->makeSite($user);
        $plan = $user->subscription->plan;
        $plan->update(['storage_mb' => 0]);

        $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertSame([], Storage::disk('public')->allFiles());

        $plan->update(['storage_mb' => 10]);

        $this->actingAs($user)->postJson(route('sites.assets.store', $site), [
            'file' => UploadedFile::fake()->image('hero.png', 400, 300),
        ])->assertOk();
    }

    public function test_template_assets_are_served(): void
    {
        $this->get('/template-assets/northwind/assets/css/style.css')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8');

        $this->get('/template-assets/northwind/../.env')->assertNotFound();
    }

    public function test_a_website_can_be_deleted_with_its_pages_uploads_and_cached_files(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $site = $this->makeSite($owner);
        $intruder = User::factory()->create();

        $site->submissions()->create(['page_path' => '/', 'data' => ['name' => 'Jane']]);
        $ticket = Ticket::factory()->create(['user_id' => $owner->id, 'site_id' => $site->id]);

        Storage::disk('public')->put('sites/'.$site->id.'/hero.jpg', 'image');

        $cacheDir = app(StaticPageCache::class)->basePath().'/'.$site->slug.'.'.Site::baseDomain();
        File::ensureDirectoryExists($cacheDir);
        File::put($cacheDir.'/index.html', '<html></html>');

        $this->actingAs($intruder)
            ->delete(route('sites.destroy', $site))
            ->assertForbidden();

        $this->assertDatabaseHas('sites', ['id' => $site->id]);

        $this->actingAs($owner)
            ->delete(route('sites.destroy', $site))
            ->assertRedirect(route('sites.index'));

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertSame(0, $site->pages()->count());
        $this->assertSame(0, FormSubmission::query()->count());
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'site_id' => null]);
        $this->assertFalse(Storage::disk('public')->directoryExists('sites/'.$site->id));
        $this->assertDirectoryDoesNotExist($cacheDir);
    }
}
