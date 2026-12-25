<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * The form that adds a product to the cart from its card: where it posts, and the hidden fields the application's cart
 * reads, such as the SKU, the quantity and the CSRF token.
 *
 * It posts to a path of the site only: its fields carry a token that no other site may receive.
 */
final readonly class AddToCart
{
    public const int MAX_FIELDS = 20;

    /**
     * @param array<int|string, string> $fields the value of each hidden field, by name; PHP makes an integer of a name
     *                                          of digits
     *
     * @throws InvalidShoppableImage with an address that is not a path of the site, a field without a name, or more
     *                               than MAX_FIELDS fields
     */
    public function __construct(
        public string $action,
        public array $fields,
    ) {
        if (!Html::isPath($action)) {
            throw InvalidShoppableImage::because(\sprintf('A product is added to the cart at a path of the site; got "%s".', $action));
        }
        if (\count($fields) > self::MAX_FIELDS) {
            throw InvalidShoppableImage::because(\sprintf('The form that adds a product to the cart has at most %d fields; got %d.', self::MAX_FIELDS, \count($fields)));
        }
        if (isset($fields[''])) {
            throw InvalidShoppableImage::because('Each field of the form that adds a product to the cart has a name.');
        }
    }
}
