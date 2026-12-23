<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Application;

use Phil\SecretSantaBundle\Application\Sealer;
use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;
use Phil\SecretSantaBundle\Domain\Exception\TamperedData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sealer::class)]
#[CoversClass(TamperedData::class)]
#[CoversClass(InvalidRequest::class)]
final class SealerTest extends TestCase
{
    public function testASealedValueOpensInItsPlace(): void
    {
        $sealer = new Sealer(str_repeat('k', 32));
        $sealed = $sealer->seal('1 rue des Lutins', 'noel', 'ana', 'address');

        self::assertStringStartsWith('v1.', $sealed);
        self::assertMatchesRegularExpression('/\Av1\.[A-Za-z0-9_-]+\z/', $sealed);
        self::assertSame(3 + (int) ceil((24 + 16 + 16) * 4 / 3), \strlen($sealed));
        self::assertSame('1 rue des Lutins', $sealer->open($sealed, 'noel', 'ana', 'address'));
        self::assertNotSame($sealed, $sealer->seal('1 rue des Lutins', 'noel', 'ana', 'address'));
    }

    public function testTheKeyIsDerivedFromTheSecretWithTheBundlesLabel(): void
    {
        $secret = str_repeat('k', 32);
        $key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'phil/secret-santa-bundle sealing v1');
        $raw = sodium_base642bin(substr(new Sealer($secret)->seal('x', 'a', 'b'), 3), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);

        self::assertSame('x', sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, 24), "a\0b", substr($raw, 0, 24), $key));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function damaged(): iterable
    {
        $sealed = new Sealer(str_repeat('k', 32))->seal('secret', 'noel', 'draw');

        yield 'another version' => ['v2.'.substr($sealed, 3)];
        yield 'no prefix' => [substr($sealed, 3)];
        yield 'prefix in the middle' => ['x'.$sealed];
        yield 'not base64' => ['v1.***'];
        yield 'too short' => ['v1.AAAA'];
        yield 'a changed byte' => [substr($sealed, 0, -2).('A' === $sealed[-2] ? 'B' : 'A').$sealed[-1]];
        yield 'empty' => [''];
    }

    #[DataProvider('damaged')]
    public function testADamagedValueDoesNotOpen(string $sealed): void
    {
        $this->expectExceptionObject(TamperedData::create());

        new Sealer(str_repeat('k', 32))->open($sealed, 'noel', 'draw');
    }

    public function testAValueDoesNotOpenInAnotherPlace(): void
    {
        $sealer = new Sealer(str_repeat('k', 32));
        $sealed = $sealer->seal('secret', 'noel', 'ana', 'address');
        $opened = [];

        foreach ([['noel', 'ben', 'address'], ['fete', 'ana', 'address'], ['noel', 'ana', 'question'], ['noelana', 'address']] as $place) {
            try {
                $opened[] = $sealer->open($sealed, ...$place);
            } catch (TamperedData) {
            }
        }

        self::assertSame([], $opened);
    }

    public function testAValueDoesNotOpenUnderAnotherSecret(): void
    {
        $sealed = new Sealer(str_repeat('k', 32))->seal('secret', 'noel', 'draw');

        $this->expectExceptionObject(TamperedData::create());

        new Sealer(str_repeat('j', 32))->open($sealed, 'noel', 'draw');
    }

    public function testTheSecretHasThirtyTwoBytesAtLeast(): void
    {
        self::assertInstanceOf(Sealer::class, new Sealer(str_repeat('k', 32)));

        $this->expectExceptionObject(InvalidRequest::because('The sealing secret has at least 32 bytes.'));

        new Sealer(str_repeat('k', 31));
    }

    public function testTheKeyStaysOutOfDumps(): void
    {
        self::assertSame([], new Sealer(str_repeat('k', 32))->__debugInfo());
        self::assertStringNotContainsString('key', print_r(new Sealer(str_repeat('k', 32)), true));
    }
}
