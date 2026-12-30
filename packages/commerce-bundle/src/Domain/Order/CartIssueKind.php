<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Order;

/**
 * What went wrong with a cart since the buyer last saw it. Each one stays on the cart, shown to the buyer, and keeps
 * it from being placed until it is resolved.
 */
enum CartIssueKind: string
{
    /** A line's unit price changed: the buyer acknowledges the new price before placing the cart. */
    case PriceChanged = 'price_changed';

    /** A line is no longer sold — sold out, withdrawn, out of the channel's selection —: the buyer removes it. */
    case Unavailable = 'unavailable';

    /** The cart holds more units of a sellable than an order may: the buyer lowers the quantity. */
    case QuantityAboveLimit = 'quantity_above_limit';

    /** The payment method chosen is no longer accepted: the buyer chooses another. */
    case PaymentMethodWithdrawn = 'payment_method_withdrawn';

    /** The delivery method chosen is no longer offered through the cart's channel: the buyer chooses another. */
    case DeliveryMethodWithdrawn = 'delivery_method_withdrawn';
}
