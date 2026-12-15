<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture;

use Phil\DddBundle\Domain\Attribute\SharedContract;
use Phil\DddBundle\Tests\Unit\Domain\Identifier\Fixture\ExampleId;

#[SharedContract]
interface ProductCatalog
{
    public function isListed(ExampleId $product): bool;
}
