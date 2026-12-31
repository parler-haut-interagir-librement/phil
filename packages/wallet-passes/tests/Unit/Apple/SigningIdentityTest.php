<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Apple;

use Closure;
use LogicException;
use Phil\WalletPasses\Apple\SigningIdentity;
use Phil\WalletPasses\Exception\InvalidIdentity;
use Phil\WalletPasses\Exception\SigningFailed;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SigningIdentity::class)]
#[CoversClass(InvalidIdentity::class)]
final class SigningIdentityTest extends TestCase
{
    private Authority $authority;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->authority = Authority::make();
        // The certificates of OpenSSL start now: the clock is a minute later.
        $this->clock = new MockClock('+1 minute');
    }

    protected function tearDown(): void
    {
        $this->authority->remove();
    }

    public function testTheSignatureLeavesTheContentOut(): void
    {
        $directory = sys_get_temp_dir().'/phil-wallet-test-'.bin2hex(random_bytes(8));
        mkdir($directory);
        file_put_contents($directory.'/content', 'what is signed');

        try {
            $identity = $this->authority->identity($this->clock);
            $identity->sign($directory.'/content', $directory.'/signature');
            self::assertStringNotContainsString('what is signed', (string) file_get_contents($directory.'/signature'));
            self::assertTrue(openssl_cms_verify($directory.'/content', \OPENSSL_CMS_BINARY | \OPENSSL_CMS_DETACHED, null, [$this->authority->path], null, null, null, $directory.'/signature', \OPENSSL_ENCODING_DER));

            $this->expectException(SigningFailed::class);
            $identity->sign($directory.'/missing', $directory.'/signature');
        } finally {
            array_map(unlink(...), array_filter([$directory.'/content', $directory.'/signature'], is_file(...)));
            rmdir($directory);
        }
    }

    public function testTheConnectionToAppleGetsTheCertificateAndItsKey(): void
    {
        [$certificate, $key] = $this->authority->passType();
        $credentials = SigningIdentity::fromPem($certificate, $key, $this->authority->path, Authority::TYPE, Authority::TEAM, $this->clock)->connectionCredentials();

        self::assertSame($certificate, $credentials['certificate']);
        self::assertTrue(openssl_x509_check_private_key($certificate, $credentials['key']));
    }

    public function testTheCertificateItsKeyAndItsIntermediateGoTogether(): void
    {
        $identity = $this->authority->identity($this->clock);

        self::assertSame(Authority::TYPE, $identity->passTypeIdentifier);
        self::assertGreaterThan($this->clock->now()->modify('+29 days'), $identity->expiresAt());
    }

    public function testAPkcs12FileGivesTheSame(): void
    {
        [$certificate, $key] = $this->authority->passType();
        self::assertTrue(openssl_pkcs12_export($certificate, $file, $key, 'password'));
        self::assertIsString($file);

        self::assertSame(Authority::TYPE, SigningIdentity::fromPkcs12($file, 'password', $this->authority->path, Authority::TYPE, Authority::TEAM, $this->clock)->passTypeIdentifier);
        $this->assertRefused('password', fn (): SigningIdentity => SigningIdentity::fromPkcs12($file, 'wrong', $this->authority->path, Authority::TYPE, Authority::TEAM, $this->clock));
    }

    public function testWhatDoesNotGoTogetherIsRefused(): void
    {
        [$certificate, $key] = $this->authority->passType();
        [, $otherKey] = $this->authority->passType();
        $other = Authority::make();

        try {
            $make = fn (string $key, string $path, string $type = Authority::TYPE, string $team = Authority::TEAM): Closure => fn (): SigningIdentity => SigningIdentity::fromPem($certificate, $key, $path, $type, $team, $this->clock);
            $path = $this->authority->path;

            $this->assertRefused('not that of the certificate', $make($otherKey, $path));
            $this->assertRefused('cannot be read', $make('no key', $path));
            $this->assertRefused('not that of this pass type', $make($key, $path, 'pass.example.other'));
            $this->assertRefused('not that of this team', $make($key, $path, Authority::TYPE, 'OTHER'));
            $this->assertRefused('not the one that issued', $make($key, $other->path));
            $this->assertRefused('cannot be read', $make($key, $path.'.missing'));
            $this->assertRefused('The certificate of the pass type cannot be read', fn (): SigningIdentity => SigningIdentity::fromPem('no certificate', $key, $path, Authority::TYPE, Authority::TEAM, $this->clock));
        } finally {
            $other->remove();
        }
    }

    public function testAnExpiredCertificateIsRefused(): void
    {
        [$certificate, $key] = $this->authority->passType();
        $this->clock->modify('+31 days');

        $this->assertRefused('The certificate of the pass type is expired', fn (): SigningIdentity => SigningIdentity::fromPem($certificate, $key, $this->authority->path, Authority::TYPE, Authority::TEAM, $this->clock));
    }

    public function testTheCertificateIsValidFromItsFirstSecondUntilItsLast(): void
    {
        [$certificate, $key] = $this->authority->passType();
        $dates = openssl_x509_parse($certificate);
        self::assertIsArray($dates);
        self::assertIsInt($dates['validFrom_time_t']);
        self::assertIsInt($dates['validTo_time_t']);
        $make = fn (int $time): Closure => fn (): SigningIdentity => SigningIdentity::fromPem($certificate, $key, $this->authority->path, Authority::TYPE, Authority::TEAM, new MockClock('@'.$time));

        self::assertInstanceOf(SigningIdentity::class, $make($dates['validFrom_time_t'])());
        self::assertInstanceOf(SigningIdentity::class, $make($dates['validTo_time_t'] - 1)());
        $this->assertRefused('not valid yet', $make($dates['validFrom_time_t'] - 1));
        $identity = $make($dates['validFrom_time_t'])();
        $this->assertRefused('expired', static function () use ($identity): void {
            $identity->checkValidAt($identity->expiresAt());
        });
        $this->assertRefused('expired', $make($dates['validTo_time_t']));
    }

    public function testAnExpiredIntermediateIsRefused(): void
    {
        [$certificate, $key] = $this->authority->passType(days: 90);
        $dates = openssl_x509_parse((string) file_get_contents($this->authority->path));
        self::assertIsArray($dates);
        self::assertIsInt($dates['validTo_time_t']);

        $this->assertRefused('The WWDR intermediate is expired', fn (): SigningIdentity => SigningIdentity::fromPem($certificate, $key, $this->authority->path, Authority::TYPE, Authority::TEAM, new MockClock('@'.$dates['validTo_time_t'])));
    }

    public function testAPassTypeIsWrittenAsAppleDoes(): void
    {
        foreach (['example.pass.ticket', 'pass.example ticket', "pass.example\n"] as $type) {
            [$certificate, $key] = $this->authority->passType($type);

            $this->assertRefused('not that of this pass type', fn (): SigningIdentity => SigningIdentity::fromPem($certificate, $key, $this->authority->path, $type, Authority::TEAM, $this->clock));
        }
    }

    public function testTheKeyIsNeitherShownNorSerialized(): void
    {
        $identity = $this->authority->identity($this->clock);

        self::assertStringNotContainsString('PRIVATE', print_r($identity, true));
        self::assertStringContainsString('(hidden)', print_r($identity, true));

        foreach ([Authority::TYPE, Authority::TEAM, $identity->expiresAt()->format(\DATE_ATOM)] as $shown) {
            self::assertStringContainsString('] => '.$shown, print_r($identity, true));
        }

        $this->expectException(LogicException::class);
        serialize($identity);
    }

    /**
     * @param Closure(): mixed $make
     */
    private function assertRefused(string $reason, Closure $make): void
    {
        try {
            $make();
        } catch (InvalidIdentity $invalidIdentity) {
            self::assertStringContainsString($reason, $invalidIdentity->getMessage());
            self::assertStringNotContainsString('BEGIN', $invalidIdentity->getMessage());

            return;
        }

        self::fail('The identity is refused.');
    }
}
