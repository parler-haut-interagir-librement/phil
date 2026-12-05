<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Infrastructure;

use OpenSSLAsymmetricKey;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PemTeamKey::class)]
final class PemTeamKeyTest extends TestCase
{
    public function testTheKeySignsES256(): void
    {
        $signature = new PemTeamKey(FakeApple::teamKey())->sign('header.payload');

        self::assertSame(64, \strlen($signature));
        self::assertTrue(FakeApple::teamKeySigned('header.payload', $signature));
        self::assertFalse(FakeApple::teamKeySigned('header.other', $signature));
    }

    public function testWhatIsNotAKeyIsRefused(): void
    {
        $this->expectExceptionObject(TeamKeyUnusable::key());

        new PemTeamKey('not a key')->sign('input');
    }

    public function testAnRsaKeyIsRefused(): void
    {
        $this->expectExceptionObject(TeamKeyUnusable::key());

        new PemTeamKey($this->pem(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]))->sign('input');
    }

    public function testAKeyOnAnotherCurveIsRefused(): void
    {
        $this->expectExceptionObject(TeamKeyUnusable::key());

        new PemTeamKey($this->pem(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']))->sign('input');
    }

    public function testTheMessageNeverCarriesTheKey(): void
    {
        try {
            new PemTeamKey('-----BEGIN PRIVATE KEY-----secret-----END PRIVATE KEY-----')->sign('input');
            self::fail('The key signed.');
        } catch (TeamKeyUnusable $teamKeyUnusable) {
            self::assertStringNotContainsString('secret', $teamKeyUnusable->getMessage());
        }
    }

    /**
     * @param array<string, int|string> $options
     */
    private function pem(array $options): string
    {
        $key = openssl_pkey_new($options);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        self::assertTrue(openssl_pkey_export($key, $pem));
        self::assertIsString($pem);

        return $pem;
    }
}
