<?php

namespace App\Services\Payments;

/**
 * A gateway whose checkout URL is built from a slow external API call.
 *
 * BillingController sends the customer to a connector page that resolves the
 * URL in a separate request, so a slow or hanging upstream never leaves the
 * checkout button stuck on "Working…".
 */
interface DeferredCheckoutGateway {}
