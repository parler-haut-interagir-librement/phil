<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeIds;

/**
 * Saves a buyer's payment method with Stripe, for `Payments::chargeOffSession()` to charge later without them — the
 * balance of a campaign, an instalment.
 *
 * 1. `customer()` creates the Stripe customer of one of the application's customers, once: Stripe holds the methods
 *    by customer.
 * 2. `setUp()` creates a SetupIntent for off-session use, whose client secret the page confirms with the Payment
 *    Element, the buyer authenticating once and agreeing to the charges the page states.
 * 3. `saved()` reads the SetupIntent back, once succeeded, as the `SavedPaymentMethod` the application keeps with that
 *    consent.
 *
 * Stripe is given the application's own reference of the customer and nothing else of the buyer.
 *
 * @throws StripeException from each call, when Stripe cannot be reached or refuses
 */
final readonly class StripeSavedMethods
{
    public function __construct(
        private StripeApi $api,
    ) {
    }

    /**
     * The Stripe customer of one of the application's customers: created once for its reference, under the
     * idempotency key `phil-customer-<reference>`, whatever the retries.
     *
     * @param string $reference the application's own, opaque reference of the customer — never an email or a name
     *
     * @return string the customer's id, `cus_…`, for the application to keep
     */
    public function customer(string $reference): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $reference)) {
            throw new InvalidArgumentException('A customer reference is 1 to 64 letters, digits, "_", ".", ":" or "-".');
        }

        return $this->api->post('/v1/customers', ['metadata' => ['phil_customer' => $reference]], 'phil-customer-'.$reference)->id('id', 'cus_')
            ?? throw StripeRequestFailed::unexpected('POST', '/v1/customers', 'no customer');
    }

    /**
     * A SetupIntent that saves a method of the type for the customer, for use off session.
     *
     * @param string $idempotencyKey the same for every try of one setup — the application's id of the consent it
     *                               records —, so that a double click saves one method
     *
     * @return array{string, string} the SetupIntent's id, `seti_…`, and the client secret the page confirms it with
     */
    public function setUp(string $customer, string $method, string $idempotencyKey): array
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method)) {
            throw new InvalidArgumentException('A Stripe payment method type is up to 32 lowercase letters, digits or "_", starting with a letter.');
        }

        $setup = $this->api->post('/v1/setup_intents', [
            'customer' => StripeIds::check($customer, 'cus_'),
            'payment_method_types' => [$method],
            'usage' => 'off_session',
            'metadata' => ['phil_channel' => StripePaymentGateway::CHANNEL],
        ], 'phil-setup-'.$idempotencyKey);
        $id = $setup->id('id', 'seti_');
        $secret = $setup->string('client_secret');

        if (null === $id || null === $secret || !str_starts_with($secret, $id.'_secret_')) {
            throw StripeRequestFailed::unexpected('POST', '/v1/setup_intents', 'no SetupIntent and client secret');
        }

        return [$id, $secret];
    }

    /**
     * The method a SetupIntent saved, once it succeeded; null while the buyer has not confirmed it, or when it failed.
     */
    public function saved(string $setupIntent): ?SavedPaymentMethod
    {
        $setup = $this->api->get('/v1/setup_intents/'.StripeIds::check($setupIntent, 'seti_'));

        if ('succeeded' !== $setup->string('status')) {
            return null;
        }

        $customer = $setup->id('customer', 'cus_');
        $method = $setup->id('payment_method', 'pm_');
        $type = $setup->strings('payment_method_types')[0] ?? null;

        if (\in_array(null, [$customer, $method, $type], true)) {
            throw StripeRequestFailed::unexpected('GET', '/v1/setup_intents', 'a succeeded SetupIntent without its customer and payment method');
        }

        return SavedPaymentMethod::of($type, $customer, $method);
    }
}
