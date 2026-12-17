<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalIds;

/**
 * The orders of PayPal's Orders API v2 the gateway creates, once the buyer approved them: completing one, and finding
 * the authorization or the capture it holds.
 *
 * An approved order moves no money until the shop completes it: captured at once, or authorized for a capture later.
 * Completing an order twice — the return page and the webhook, a retry — sends the same `PayPal-Request-Id`, and an
 * order PayPal says is already completed counts as completed.
 */
final readonly class PayPalOrders
{
    /** PayPal's issues of an order completed before: by the other path, or by a request it no longer remembers. */
    private const array ALREADY_COMPLETED = ['ORDER_ALREADY_CAPTURED', 'ORDER_ALREADY_AUTHORIZED'];

    public function __construct(
        private PayPalApi $api,
    ) {
    }

    /**
     * Captures or authorizes an approved order, as its intent says.
     *
     * @param string $intent `CAPTURE` or `AUTHORIZE`, the order's intent
     *
     * @return bool false when PayPal refuses to complete it — the buyer's funding declined, the order not approved —,
     *              which no retry changes
     *
     * @throws PayPalException when PayPal cannot be reached, or fails
     */
    public function complete(string $order, string $intent): bool
    {
        $action = match ($intent) {
            'CAPTURE' => 'capture',
            'AUTHORIZE' => 'authorize',
            default => throw new InvalidArgumentException('A PayPal order is captured or authorized: its intent is "CAPTURE" or "AUTHORIZE".'),
        };

        try {
            $this->api->post('/v2/checkout/orders/'.PayPalIds::check($order).'/'.$action, '{}', 'phil-complete-'.$order);
        } catch (PayPalRequestFailed $payPalRequestFailed) {
            if (422 !== $payPalRequestFailed->status) {
                throw $payPalRequestFailed;
            }

            return \in_array($payPalRequestFailed->issue, self::ALREADY_COMPLETED, true);
        }

        return true;
    }

    /**
     * The id of the first authorization or capture of the order in one of these states.
     *
     * @param 'authorizations'|'captures' $kind
     * @param list<string>                $states
     *
     * @throws PayPalException when PayPal cannot be reached, or refuses
     */
    public function find(string $order, string $kind, array $states): ?string
    {
        foreach ($this->api->get('/v2/checkout/orders/'.PayPalIds::check($order))->list('purchase_units') as $unit) {
            foreach ($unit->object('payments')->list($kind) as $payment) {
                $id = $payment->id('id');

                if (null !== $id && \in_array($payment->string('status'), $states, true)) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * The order of a capture, for a refund made at PayPal, which names only its capture.
     *
     * @throws PayPalException when PayPal cannot be reached, or refuses
     */
    public function ofCapture(string $capture): ?string
    {
        return $this->api->get('/v2/payments/captures/'.PayPalIds::check($capture))->object('supplementary_data')->object('related_ids')->id('order_id');
    }
}
