<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGateways;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentGatewaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_gateway_classes_are_ignored(): void
    {
        config(['payments.gateways' => [
            'missing' => 'App\\Services\\Payments\\Gateways\\MissingGateway',
            'wrong' => \stdClass::class,
            'sandbox' => SandboxGateway::class,
        ]]);

        $gateways = app(PaymentGateways::class);

        $this->assertSame(['sandbox'], array_keys($gateways->gateways()));
        $this->assertInstanceOf(PaymentGateway::class, $gateways->find('sandbox'));
        $this->assertNull($gateways->find('missing'));
        $this->assertNull($gateways->find('unknown'));
        $this->assertTrue($gateways->isEnabled(PaymentGateways::MANUAL));
        $this->assertFalse($gateways->isEnabled('unknown'));
    }

    public function test_stored_settings_override_the_default_method_state(): void
    {
        config(['payments.gateways' => ['sandbox' => SandboxGateway::class]]);

        Settings::set('payment_methods', json_encode(['manual' => false, 'sandbox' => true]));

        $gateways = app(PaymentGateways::class);

        $this->assertSame(['sandbox'], array_keys($gateways->enabled()));
        $this->assertFalse($gateways->isEnabled(PaymentGateways::MANUAL));
        $this->assertTrue($gateways->isEnabled('sandbox'));
    }

    public function test_gateway_is_disabled_for_a_blocked_country(): void
    {
        config([
            'payments.gateways' => ['sandbox' => SandboxGateway::class],
            'payments.requirements.sandbox' => ['billing' => false, 'blocked_countries' => ['US']],
        ]);

        Settings::set('payment_methods', json_encode(['manual' => false, 'sandbox' => true]));

        $blocked = User::factory()->create(['billing_country' => 'US']);
        $allowed = User::factory()->create(['billing_country' => 'DE']);

        $gateways = app(PaymentGateways::class);

        $this->assertFalse($gateways->isEnabled('sandbox', $blocked));
        $this->assertSame('country', $gateways->unavailableReason('sandbox', $blocked));
        $this->assertTrue($gateways->isEnabled('sandbox', $allowed));
        $this->assertSame(['sandbox'], array_keys($gateways->enabled($allowed)));
    }

    public function test_gateway_requiring_billing_details_stays_disabled_until_provided(): void
    {
        config([
            'payments.gateways' => ['sandbox' => SandboxGateway::class],
            'payments.requirements.sandbox' => ['billing' => true, 'blocked_countries' => []],
        ]);

        Settings::set('payment_methods', json_encode(['manual' => false, 'sandbox' => true]));

        $user = User::factory()->create();
        $gateways = app(PaymentGateways::class);

        $this->assertFalse($gateways->isEnabled('sandbox', $user));
        $this->assertSame('billing', $gateways->unavailableReason('sandbox', $user));

        $user->forceFill([
            'billing_name' => 'Ada Lovelace',
            'billing_address_line1' => '1 Main St',
            'billing_city' => 'Berlin',
            'billing_postal_code' => '10115',
            'billing_country' => 'DE',
        ])->save();

        $this->assertTrue($gateways->isEnabled('sandbox', $user->fresh()));
        $this->assertSame(['sandbox'], array_keys($gateways->enabled($user->fresh())));
    }

    public function test_stored_requirement_settings_override_config_defaults(): void
    {
        config([
            'payments.gateways' => ['sandbox' => SandboxGateway::class],
            'payments.requirements.sandbox' => ['billing' => false, 'blocked_countries' => []],
        ]);

        Settings::set('payment_requires_billing', json_encode(['sandbox' => true]));
        Settings::set('payment_blocked_countries', json_encode(['sandbox' => ['us', 'IR']]));

        $method = app(PaymentGateways::class)->methods()['sandbox'];

        $this->assertTrue($method['requires_billing']);
        $this->assertSame(['US', 'IR'], $method['blocked_countries']);
    }
}
