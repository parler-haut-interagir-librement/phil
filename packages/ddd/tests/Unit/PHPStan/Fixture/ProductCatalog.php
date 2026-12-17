<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Unit\PHPStan\Fixture;

use Phil\Ddd\Attribute\SharedContract;
use Phil\Ddd\Tests\Unit\Identifier\Fixture\ExampleId;

#[SharedContract]
interface ProductCatalog
{
    public function isListed(ExampleId $product): bool;
}
