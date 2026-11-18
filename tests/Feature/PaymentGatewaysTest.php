<?php

namespace Tests\Feature;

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
}
