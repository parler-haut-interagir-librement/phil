<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan;

use Override;
use Phil\DddBundle\Infrastructure\PHPStan\SharedContractRule;
use Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture\Mutable;
use Phil\DddBundle\Tests\Unit\Infrastructure\PHPStan\Fixture\PriceList;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * @extends RuleTestCase<SharedContractRule>
 *
 * @internal
 */
#[CoversClass(SharedContractRule::class)]
final class SharedContractRuleTest extends RuleTestCase
{
    #[Test]
    public function anInterfaceIsShared(): void
    {
        $this->analyse([$this->fixture('ProductCatalog.php')], []);
    }

    #[Test]
    public function aClassWithoutTheAttributeIsNotChecked(): void
    {
        $this->analyse([$this->fixture('Product.php')], []);
    }

    #[Test]
    public function aClassIsRefused(): void
    {
        $this->analyse([$this->fixture('PriceList.php'), $this->fixture('Mutable.php')], [
            [Mutable::class.' carries #[SharedContract] but is not an interface: a context shares its interfaces only.', 13],
            [PriceList::class.' carries #[SharedContract] but is not an interface: a context shares its interfaces only.', 9],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new SharedContractRule();
    }

    private function fixture(string $file): string
    {
        return __DIR__.'/Fixture/'.$file;
    }
}
