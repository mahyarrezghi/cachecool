<?php

namespace Tests\Feature;

use App\Jobs\ClassifyFormSubmission;
use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\FormSubmission;
use App\Models\Site;
use App\Models\User;
use App\Services\Ai\SpamClassifier;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FormSubmissionSpamTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        Settings::set(AiSettings::SPAM_ENABLED, '1');
        Settings::set(AiSettings::SPAM_MODEL, 'jev-1.14.0');
        Settings::set(AiSettings::BASE_URL, 'https://api.example.test/v1');
        app(AiSettings::class)->storeApiKey('sk-test-key');

        $this->user = User::factory()->create();

        $this->site = Site::factory()->for($this->user)->create([
            'name' => 'Acme Plumbing',
            'description' => 'A plumber in Leeds.',
            'slug' => 'acme',
            'contact_email' => 'owner@example.com',
            'contact_email_verified_at' => now(),
        ]);

        $this->site->pages()->create([
            'path' => '/',
            'template_file' => 'index.blade.php',
            'title' => 'Home',
            'content' => [
                'hero_heading' => 'Emergency plumber in Leeds',
                'body' => ['text' => 'We fix leaks and broken boilers.'],
            ],
        ]);
    }

    public function test_a_spam_submission_is_flagged_and_not_emailed(): void
    {
        Http::fake([
            '*' => Http::response($this->jevReply('spam', 0.94, 'sales', 'later')),
        ]);

        $submission = $this->submission(['message' => 'Cheap backlinks for your site. Buy now!']);

        $this->runJob($submission);

        $submission->refresh();

        $this->assertTrue($submission->is_spam);
        $this->assertEqualsWithDelta(0.94, $submission->spam_score, 0.001);
        $this->assertSame('sales', $submission->intent);
        $this->assertSame('later', $submission->urgency);
        $this->assertNotNull($submission->spam_checked_at);
        Mail::assertNothingQueued();
    }

    public function test_a_legitimate_submission_stays_in_the_inbox_and_is_emailed(): void
    {
        Http::fake([
            '*' => Http::response($this->jevReply('legitimate', 0.03, 'quote', 'now')),
        ]);

        $submission = $this->submission(['name' => 'Jane', 'message' => 'My boiler is leaking. Can you visit?']);

        $this->runJob($submission);

        $submission->refresh();

        $this->assertFalse($submission->is_spam);
        $this->assertEqualsWithDelta(0.03, $submission->spam_score, 0.001);
        $this->assertSame('quote', $submission->intent);
        $this->assertSame('now', $submission->urgency);
        Mail::assertQueued(ContactFormMail::class);

        Http::assertSent(function (Request $request) {
            return str_ends_with($request->url(), '/v1/systemone')
                && $request['model'] === 'jev-1.14.0'
                && $request['state']['business']['name'] === 'Acme Plumbing'
                && str_contains($request['state']['business']['page_copy'], 'Emergency plumber in Leeds')
                && $request['state']['submission']['fields']['message'] === 'My boiler is leaking. Can you visit?'
                && $request['questions']['intent']['type'] === 'choice'
                && $request['questions']['urgency']['type'] === 'choice';
        });
    }

    public function test_a_provider_error_keeps_the_submission_in_the_inbox_and_emails_the_owner(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Upstream unavailable']], 500),
        ]);

        $submission = $this->submission(['message' => 'Please call me back.']);

        $this->runJob($submission);

        $submission->refresh();

        $this->assertFalse($submission->is_spam);
        $this->assertNull($submission->spam_score);
        $this->assertNotNull($submission->spam_checked_at);
        Mail::assertQueued(ContactFormMail::class);
    }

    public function test_detection_is_skipped_when_disabled(): void
    {
        Settings::set(AiSettings::SPAM_ENABLED, '0');
        Http::fake();

        $submission = $this->submission(['message' => 'Hello']);

        $this->runJob($submission);

        $submission->refresh();

        $this->assertFalse($submission->is_spam);
        $this->assertNotNull($submission->spam_checked_at);
        Mail::assertQueued(ContactFormMail::class);
        Http::assertNothingSent();
    }

    public function test_the_inbox_hides_spam_and_the_spam_folder_shows_it(): void
    {
        $legitimate = $this->submission(['message' => 'Genuine leak question']);
        $spam = $this->submission(['message' => 'Buy cheap backlinks now']);

        $spam->update(['is_spam' => true, 'spam_score' => 0.91, 'spam_checked_at' => now()]);

        $this->assertSame(1, FormSubmission::unreadForUser($this->user->id));

        $this->actingAs($this->user)
            ->get(route('sites.submissions.index', $this->site))
            ->assertOk()
            ->assertSee('Genuine leak question')
            ->assertDontSee('Buy cheap backlinks now');

        $this->actingAs($this->user)
            ->get(route('sites.submissions.index', ['site' => $this->site, 'folder' => 'spam']))
            ->assertOk()
            ->assertSee('Buy cheap backlinks now')
            ->assertDontSee('Genuine leak question');

        $this->assertNotNull($legitimate->refresh()->read_at);
        $this->assertNull($spam->refresh()->read_at);
    }

    public function test_the_inbox_can_be_filtered_by_message_type(): void
    {
        $quote = $this->submission(['message' => 'How much to fix a tap?']);
        $complaint = $this->submission(['message' => 'You broke my boiler']);

        $quote->update(['intent' => 'quote']);
        $complaint->update(['intent' => 'complaint']);

        $this->actingAs($this->user)
            ->get(route('sites.submissions.index', ['site' => $this->site, 'intent' => 'complaint']))
            ->assertOk()
            ->assertSee('You broke my boiler')
            ->assertDontSee('How much to fix a tap?');
    }

    public function test_a_submission_can_be_moved_between_inbox_and_spam(): void
    {
        $submission = $this->submission(['message' => 'Maybe spam']);

        $this->actingAs($this->user)
            ->patch(route('sites.submissions.spam', [$this->site, $submission]), ['spam' => 1])
            ->assertRedirect();

        $this->assertTrue($submission->refresh()->is_spam);

        $this->actingAs($this->user)
            ->patch(route('sites.submissions.spam', [$this->site, $submission]), ['spam' => 0])
            ->assertRedirect();

        $this->assertFalse($submission->refresh()->is_spam);
    }

    public function test_all_spam_can_be_deleted_at_once(): void
    {
        $inbox = $this->submission(['message' => 'Keep me']);
        $spam = $this->submission(['message' => 'Delete me']);
        $spam->update(['is_spam' => true]);

        $this->actingAs($this->user)
            ->delete(route('sites.submissions.destroy-all', $this->site))
            ->assertRedirect();

        $this->assertModelMissing($spam);
        $this->assertModelExists($inbox);
    }

    /**
     * @param  array<string, string>  $data
     */
    private function submission(array $data): FormSubmission
    {
        return $this->site->submissions()->create([
            'page_path' => '/',
            'data' => $data,
            'ip' => '127.0.0.1',
        ]);
    }

    private function runJob(FormSubmission $submission): void
    {
        (new ClassifyFormSubmission($submission->id))->handle(app(SpamClassifier::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function jevReply(string $choice, float $spamProbability, string $intent = 'question', string $urgency = 'soon'): array
    {
        return [
            'model' => 'jev-1.14.0',
            'answers' => [
                'category' => [
                    'type' => 'choice',
                    'choice' => $choice,
                    'confidence' => max($spamProbability, 1 - $spamProbability),
                    'probabilities' => [
                        'legitimate' => 1 - $spamProbability,
                        'spam' => $spamProbability,
                    ],
                ],
                'intent' => [
                    'type' => 'choice',
                    'choice' => $intent,
                    'confidence' => 1.0,
                    'probabilities' => [$intent => 1.0],
                ],
                'urgency' => [
                    'type' => 'choice',
                    'choice' => $urgency,
                    'confidence' => 1.0,
                    'probabilities' => [$urgency => 1.0],
                ],
            ],
            'usage' => ['input_tokens' => 120, 'output_tokens' => 4],
        ];
    }
}
