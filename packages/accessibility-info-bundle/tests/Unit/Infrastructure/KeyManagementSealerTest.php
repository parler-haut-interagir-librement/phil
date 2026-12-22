<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Infrastructure;

use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use Phil\AccessibilityInfoBundle\Infrastructure\KeyManagement\KeyManagementSealer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\KeyManagement\Test\InMemoryKms;

#[CoversClass(KeyManagementSealer::class)]
final class KeyManagementSealerTest extends TestCase
{
    public function testItSealsAndOpensUnderTheSameContext(): void
    {
        $sealer = new KeyManagementSealer(new InMemoryKms('kms'), 'needs');
        $sealed = $sealer->seal('{"features":["lsq"]}', 'salon:ada');

        self::assertStringNotContainsString('lsq', (string) base64_decode($sealed, true));
        self::assertSame('{"features":["lsq"]}', $sealer->open($sealed, 'salon:ada'));
    }

    public function testItDoesNotOpenUnderAnotherContext(): void
    {
        $sealer = new KeyManagementSealer(new InMemoryKms('kms'), 'needs');

        $this->expectException(UnreadableAccessNeeds::class);
        $this->expectExceptionMessageIsOrContains('Sealed access needs do not open');

        $sealer->open($sealer->seal('needs', 'salon:ada'), 'salon:grace');
    }

    public function testItDoesNotOpenSomethingElse(): void
    {
        $this->expectException(UnreadableAccessNeeds::class);

        new KeyManagementSealer(new InMemoryKms('kms'), 'needs')->open('not base64 !', 'salon:ada');
    }

    public function testItDoesNotOpenAnEnvelopeTooShort(): void
    {
        $this->expectException(UnreadableAccessNeeds::class);

        new KeyManagementSealer(new InMemoryKms('kms'), 'needs')->open(base64_encode('abc'), 'salon:ada');
    }

    public function testItDoesNotOpenThroughAnotherKms(): void
    {
        $sealed = new KeyManagementSealer(new InMemoryKms('one'), 'needs')->seal('needs', 'salon:ada');

        $this->expectException(UnreadableAccessNeeds::class);

        new KeyManagementSealer(new InMemoryKms('two'), 'needs')->open($sealed, 'salon:ada');
    }
}
