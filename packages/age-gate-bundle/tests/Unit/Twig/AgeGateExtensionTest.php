<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Twig;

use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateExtension;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Table;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AgeGateExtension::class)]
final class AgeGateExtensionTest extends TestCase
{
    public function testTheDecisionIsWrittenAsItsValue(): void
    {
        $site = new Site();

        self::assertSame('allowed', $site->decisions->decision(0));
        self::assertSame('signal-needed', $site->decisions->decision(new Table(18)));

        $site->check->declare('0-13');

        self::assertSame('refused', $site->decisions->decision(18));
        self::assertSame('refused', $site->decisions->decision(new Table(14)));
    }
}
