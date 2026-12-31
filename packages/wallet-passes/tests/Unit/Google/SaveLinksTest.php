<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Google;

use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Google\SaveLinks;
use Phil\WalletPasses\Google\ServiceAccount;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SaveLinks::class)]
#[CoversClass(ServiceAccount::class)]
final class SaveLinksTest extends TestCase
{
    public function testTheLinkIsSignedAndHoldsIdentifiersOnly(): void
    {
        [$json, $publicKey] = Authority::serviceAccount();
        $link = new SaveLinks(ServiceAccount::fromJson($json), ['https://example.org'], new MockClock('2027-01-02T03:04:05Z'))->linkTo(Passes::ticket('Ada Example'));

        self::assertStringStartsWith('https://pay.google.com/gp/v/save/', $link);
        self::assertLessThanOrEqual(1800, \strlen($link));

        $parts = explode('.', substr($link, \strlen('https://pay.google.com/gp/v/save/')));
        self::assertCount(3, $parts);
        self::assertSame(1, openssl_verify($parts[0].'.'.$parts[1], $this->decoded($parts[2]), $publicKey, \OPENSSL_ALGO_SHA256));
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'abc123'], json_decode($this->decoded($parts[0]), true));

        $claims = $this->decoded($parts[1]);
        self::assertSame([
            'iss' => 'wallet@example.iam.gserviceaccount.com',
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => 1798859045,
            'origins' => ['https://example.org'],
            'payload' => ['eventTicketObjects' => [['id' => '3388000000012345678.ticket-1', 'classId' => '3388000000012345678.event-1']]],
        ], json_decode($claims, true));
        self::assertStringContainsString('"https://example.org"', $claims);
        self::assertStringNotContainsString('Ada', $claims);
        self::assertStringNotContainsString('ADMIT-42', $claims);
    }

    public function testTheFinalSlashOfAnOriginIsRemoved(): void
    {
        $link = new SaveLinks(ServiceAccount::fromJson(Authority::serviceAccount()[0]), ['https://example.org/'], new MockClock())->linkTo(Passes::ticket());

        self::assertStringContainsString('"origins":["https://example.org"]', $this->decoded(explode('.', $link)[3] ?? ''));
    }

    public function testAnOriginHasNoPath(): void
    {
        $this->expectException(PassRefused::class);

        new SaveLinks(ServiceAccount::fromJson(Authority::serviceAccount()[0]), ['https://example.org/tickets'], new MockClock());
    }

    public function testALinkMayHaveTheWholeLength(): void
    {
        $account = ServiceAccount::fromJson(Authority::serviceAccount()[0]);
        $lengths = [];

        try {
            for ($characters = 1;; ++$characters) {
                $origins = array_map(static fn (string $name): string => 'https://'.$name.'.example.org', [...array_fill(0, 15, str_repeat('a', 20)), str_repeat('a.', $characters).'a']);
                $lengths[] = \strlen(new SaveLinks($account, $origins, new MockClock())->linkTo(Passes::ticket()));
            }
        } catch (PassRefused) {
            self::assertNotSame([], $lengths);
            self::assertSame(SaveLinks::MAX_CHARACTERS, max($lengths));
        }
    }

    public function testALinkTooLongIsRefused(): void
    {
        $origins = array_map(static fn (int $number): string => 'https://a-rather-long-name-'.$number.'.example.org', range(1, 40));

        $this->expectException(PassRefused::class);
        new SaveLinks(ServiceAccount::fromJson(Authority::serviceAccount()[0]), $origins, new MockClock())->linkTo(Passes::ticket());
    }

    private function decoded(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'), true);
    }
}
