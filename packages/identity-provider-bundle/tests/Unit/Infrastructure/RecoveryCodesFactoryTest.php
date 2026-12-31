<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Domain\Security\RecoveryCodes;
use Phil\IdentityProviderBundle\Infrastructure\Secret\RecoveryCodesFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecoveryCodes::class)]
#[CoversClass(RecoveryCodesFactory::class)]
final class RecoveryCodesFactoryTest extends TestCase
{
    public function testTheCodesKeptUnderAFormerSecretStillMatch(): void
    {
        $current = str_repeat('c', 32);
        $former = str_repeat('f', 32);
        $code = 'ABCDE-FGHJK';
        $kept = [null, RecoveryCodesFactory::create($current)->hash('22222-33333'), RecoveryCodesFactory::create($former)->hash($code)];
        $rotated = RecoveryCodesFactory::create($current, [str_repeat('o', 32), $former]);

        self::assertNull(RecoveryCodesFactory::create($current)->match($code, $kept));
        self::assertSame(2, $rotated->match($code, $kept));
        self::assertSame(1, $rotated->match('22222-33333', $kept));
        self::assertNull($rotated->match('44444-55555', $kept));
        self::assertSame(RecoveryCodesFactory::create($current)->hash($code), $rotated->hash($code));
    }

    public function testAFormerSecretTooShortIsRefused(): void
    {
        $this->expectExceptionObject(InvalidValue::because('A former secret of the identity provider holds at least 32 bytes.'));

        RecoveryCodesFactory::create(str_repeat('c', 32), [str_repeat('f', 31)]);
    }

    public function testAFormerKeyTooShortIsRefused(): void
    {
        $this->expectExceptionObject(InvalidValue::because('The key of the recovery codes holds at least 32 bytes.'));

        new RecoveryCodes(str_repeat('c', 32), [str_repeat('f', 31)]);
    }
}
