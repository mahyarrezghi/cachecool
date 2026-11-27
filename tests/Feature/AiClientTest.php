<?php

namespace Tests\Feature;

use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Support\AiSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Settings::set(AiSettings::ENABLED, '1');
        Settings::set(AiSettings::BASE_URL, 'https://api.example.test/v1');
        Settings::set(AiSettings::MODEL, 'example-model');
        app(AiSettings::class)->storeApiKey('sk-secret-value');
    }

    public function test_the_token_cap_is_omitted_by_default(): void
    {
        Http::fake([
            '*' => Http::response($this->reply('{"ok":true}')),
        ]);

        $result = app(AiClient::class)->generate('System', ['key' => 'value']);

        $this->assertSame(['ok' => true], $result);

        Http::assertSent(function (Request $request) {
            return ! array_key_exists('max_tokens', $request->data());
        });
    }

    public function test_a_supplied_token_cap_is_sent(): void
    {
        Http::fake([
            '*' => Http::response($this->reply('{"ok":true}')),
        ]);

        app(AiClient::class)->generate('System', ['key' => 'value'], 2048);

        Http::assertSent(function (Request $request) {
            return ($request->data()['max_tokens'] ?? null) === 2048;
        });
    }

    public function test_an_empty_reply_caused_by_the_token_cap_is_retried_without_it(): void
    {
        Http::fakeSequence()
            ->push($this->reply('', 'length'), 200)
            ->push($this->reply('{"ok":true}'), 200);

        $result = app(AiClient::class)->generate('System', ['key' => 'value'], 1024);

        $this->assertSame(['ok' => true], $result);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            return array_key_exists('max_tokens', $request->data());
        });
        Http::assertSent(function (Request $request) {
            return ! array_key_exists('max_tokens', $request->data());
        });
    }

    public function test_an_empty_reply_without_a_cap_reports_a_clear_error(): void
    {
        Http::fake([
            '*' => Http::response($this->reply('', 'stop')),
        ]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('returned an empty reply');

        app(AiClient::class)->generate('System', ['key' => 'value']);
    }

    public function test_a_length_truncated_empty_reply_names_the_token_limit(): void
    {
        Http::fake([
            '*' => Http::response($this->reply('', 'length')),
        ]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('ran out of output tokens');

        app(AiClient::class)->generate('System', ['key' => 'value']);
    }

    /**
     * @return array<string, mixed>
     */
    private function reply(string $content, string $finishReason = 'stop'): array
    {
        return [
            'choices' => [[
                'message' => ['content' => $content],
                'finish_reason' => $finishReason,
            ]],
        ];
    }
}
