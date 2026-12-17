<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

/**
 * Without the attribute, the class is the context's own, whatever it carries.
 */
final class ProductForgotten
{
    public function __construct(
        public Product $product,
    ) {
    }
}
