<?php

namespace Tests\Feature;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\Site;
use App\Models\User;
use App\Services\Templates\HtmlDocument;
use App\Services\Templates\TemplateRepository;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\PostsTenantForms;
use Tests\TestCase;

class TemplateFormSubmissionTest extends TestCase
{
    use PostsTenantForms, RefreshDatabase;

    public function test_every_template_form_stores_well_formed_submission_data(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        Cache::flush();
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $repository = app(TemplateRepository::class);

        foreach ($repository->all() as $slug => $template) {
            $site = $admin->sites()->create([
                'name' => $template['name'],
                'slug' => 'form-'.$slug,
                'template_slug' => $slug,
                'contact_email' => 'owner@example.com',
                'contact_email_verified_at' => now(),
            ]);

            foreach ($template['pages'] as $page) {
                $site->pages()->create([
                    'path' => $page['path'],
                    'template_file' => $page['file'],
                    'title' => $page['title'],
                ]);
            }

            $host = 'http://'.$site->slug.'.'.Site::baseDomain();

            foreach ($template['pages'] as $page) {
                $response = $this->get($host.$page['path']);
                $response->assertOk();

                $dom = HtmlDocument::load((string) $response->getContent());
                $xpath = HtmlDocument::xpath($dom);

                foreach ($xpath->query('//form[@data-cc-form="1"]') as $form) {
                    if (! $form instanceof DOMElement) {
                        continue;
                    }

                    $formId = $form->getAttribute('data-cc-form-id');
                    $payload = $this->payloadFor($xpath, $form);
                    $payload['_cc_page'] = $page['path'];
                    $payload['_cc_form'] = $formId;
                    $payload['_cc_hp'] = '';

                    $expected = $page['path'] === '/' ? '/?sent=1' : $page['path'].'?sent=1';
                    $expected .= '&form='.rawurlencode($formId);

                    $response = $this->postTenantForm($host.'/_cc/forms', $payload);

                    $this->assertNotSame(429, $response->status(), "Rate limited for {$slug} {$page['path']} form {$formId}.");
                    $response->assertRedirect($expected);

                    if ($slug === 'bloom' && $page['path'] === '/contact') {
                        $rendered = $this->get($host.$expected);
                        $rendered->assertOk();
                        $rendered->assertSee('role="status"', false);
                        $rendered->assertSee('aria-live="polite"', false);
                    }

                    $submission = $site->submissions()
                        ->where('page_path', $page['path'])
                        ->latest('id')
                        ->first();

                    $this->assertNotNull($submission, "No submission stored for {$slug} {$page['path']} form {$formId}.");
                    $this->assertIsArray($submission->data);
                    $this->assertNotEmpty($submission->data);

                    foreach ($submission->data as $key => $value) {
                        $this->assertIsString($key);
                        $this->assertIsString($value);
                        $this->assertStringStartsNotWith('_cc_', $key);
                        $this->assertLessThanOrEqual(2000, mb_strlen($value));
                    }

                    foreach ($payload as $key => $value) {
                        if (str_starts_with($key, '_cc_')) {
                            continue;
                        }

                        $this->assertArrayHasKey($key, $submission->data, "Missing '{$key}' for {$slug} {$page['path']} form {$formId}.");
                        $this->assertSame(trim((string) $value), $submission->data[$key], "Wrong '{$key}' for {$slug} {$page['path']} form {$formId}.");
                    }

                    if (isset($payload['email'])) {
                        $this->assertNotFalse(
                            filter_var($submission->data['email'], FILTER_VALIDATE_EMAIL),
                            "Invalid email stored for {$slug} {$page['path']} form {$formId}."
                        );
                    }

                    if (isset($payload['name'])) {
                        $this->assertNotSame('', trim($submission->data['name']), "Empty name stored for {$slug} {$page['path']} form {$formId}.");
                    }

                    Mail::assertQueued(ContactFormMail::class, function (ContactFormMail $mail) use ($submission, $payload): bool {
                        if ((int) $mail->submission->id !== (int) $submission->id) {
                            return false;
                        }

                        if (isset($payload['email'])) {
                            return ($mail->envelope()->replyTo[0]->address ?? null) === $payload['email'];
                        }

                        return true;
                    });
                }
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function payloadFor(DOMXPath $xpath, DOMElement $form): array
    {
        $payload = [];
        $groups = [];

        foreach ($xpath->query('.//input|.//textarea|.//select', $form) as $field) {
            if (! $field instanceof DOMElement) {
                continue;
            }

            $name = $field->getAttribute('name');

            if ($name === '' || str_starts_with($name, '_cc_') || str_starts_with($name, '_token')) {
                continue;
            }

            if ($field->hasAttribute('disabled')) {
                continue;
            }

            $tag = strtolower($field->nodeName);

            if ($tag === 'textarea') {
                $payload[$name] = 'Test message';

                continue;
            }

            if ($tag === 'select') {
                $option = $xpath->query('.//option', $field)->item(0);

                if ($option instanceof DOMElement) {
                    $payload[$name] = $option->getAttribute('value') !== ''
                        ? $option->getAttribute('value')
                        : trim($option->textContent);
                }

                continue;
            }

            $type = strtolower($field->getAttribute('type') ?: 'text');

            if (in_array($type, ['submit', 'button', 'reset', 'file', 'image'], true)) {
                continue;
            }

            if (in_array($type, ['radio', 'checkbox'], true)) {
                if (isset($groups[$name])) {
                    continue;
                }

                $groups[$name] = true;
                $payload[$name] = $field->getAttribute('value') ?: 'yes';

                continue;
            }

            $payload[$name] = match ($type) {
                'email' => 'jane@example.com',
                'tel' => '+441174960155',
                'url' => 'https://example.com',
                'date' => '2026-12-01',
                'number' => '2',
                'hidden' => $field->getAttribute('value') !== '' ? $field->getAttribute('value') : 'test',
                default => 'Test value',
            };
        }

        return $payload;
    }
}
