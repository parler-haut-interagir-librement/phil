<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftClaims;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MicrosoftClaims::class)]
#[CoversClass(MicrosoftSettings::class)]
final class MicrosoftClaimsTest extends TestCase
{
    private const array CLAIMS = ['tid' => 'aaaabbbb-0000-cccc-1111-dddd2222eeee', 'oid' => '690222be-ff1a-4d56-abd1-7e4f7d38e474', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com'];

    #[DataProvider('subjects')]
    public function testATenantOrAnObjectOutOfShapeIsRefused(mixed $id): void
    {
        foreach (['tid', 'oid'] as $claim) {
            try {
                $this->claims()->identity([$claim => $id] + self::CLAIMS);
                self::fail(\sprintf('The claim "%s" was accepted.', $claim));
            } catch (Refused $refused) {
                self::assertSame(['external.failed'], $refused->reasons);
            }
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function subjects(): iterable
    {
        yield 'none' => [null];
        yield 'empty' => [''];
        yield 'a list' => [['690222be-ff1a-4d56-abd1-7e4f7d38e474']];
        yield 'capitals' => ['690222BE-FF1A-4D56-ABD1-7E4F7D38E474'];
        yield 'more before' => ['a690222be-ff1a-4d56-abd1-7e4f7d38e474'];
        yield 'a line break' => ["690222be-ff1a-4d56-abd1-7e4f7d38e474\n"];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsKeptOnlyInShapeAndNeverVerified(mixed $address, ?string $kept): void
    {
        $identity = $this->claims()->identity(['email' => $address] + self::CLAIMS);

        self::assertSame($kept, $identity->email);
        self::assertFalse($identity->emailVerified);
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function addresses(): iterable
    {
        yield 'none' => [null, null];
        yield 'a list' => [['ada@example.com'], null];
        yield 'no domain' => ['ada', null];
        yield 'two signs' => ['ada@b@example.com', null];
        yield 'a space first' => [' ada@example.com', null];
        yield 'a line break' => ["ada@example.com\n", null];
        yield 'the longest' => [str_repeat('a', 242).'@example.com', str_repeat('a', 242).'@example.com'];
        yield 'too long' => [str_repeat('a', 243).'@example.com', null];
    }

    #[DataProvider('names')]
    public function testANameIsKeptOnlyWhenAskedForAndCleaned(mixed $name, ?string $kept): void
    {
        $claims = ['name' => $name] + self::CLAIMS;

        self::assertNull($this->claims()->identity($claims)->displayName);
        self::assertSame($kept, $this->claims(true)->identity($claims)->displayName);
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function names(): iterable
    {
        yield 'as it is' => ['Ada Lovelace', 'Ada Lovelace'];
        yield 'control characters' => [" Ada\u{202E}\r\nLovelace ", 'Ada Lovelace'];
        yield 'nothing left' => ["\u{200B} ", null];
        yield 'not text' => ["\xff", null];
        yield 'a list' => [['Ada'], null];
        yield 'too long' => [str_repeat('é', 201), str_repeat('é', 200)];
    }

    /**
     * @param array{clientId?: string, tenant?: string, prompt?: string, attemptLifetime?: int, clockSkew?: int} $settings
     */
    #[DataProvider('settings')]
    public function testSettingsOutOfRangeAreRefused(array $settings, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));
        new MicrosoftSettings(...['clientId' => 'a', ...$settings]);
    }

    /**
     * @return iterable<string, array{array{clientId?: string, tenant?: string, prompt?: string, attemptLifetime?: int, clockSkew?: int}, string}>
     */
    public static function settings(): iterable
    {
        yield 'no client ID' => [['clientId' => ''], 'The client ID is 1 to 255 bytes.'];
        yield 'too long a client ID' => [['clientId' => str_repeat('a', 256)], 'The client ID is 1 to 255 bytes.'];
        yield 'a domain for a tenant' => [['tenant' => 'contoso.onmicrosoft.com'], 'The tenant is "common", "organizations", "consumers" or the ID of a tenant, a lowercase GUID.'];
        yield 'a silent prompt' => [['prompt' => 'none'], 'The prompt is "login", "consent", "select_account" or none.'];
        yield 'too short a wait' => [['attemptLifetime' => 59], 'A sign-in waits 60 to 3600 seconds for its answer.'];
        yield 'too long a wait' => [['attemptLifetime' => 3601], 'A sign-in waits 60 to 3600 seconds for its answer.'];
        yield 'a negative skew' => [['clockSkew' => -1], 'The clock skew is 0 to 300 seconds.'];
        yield 'too wide a skew' => [['clockSkew' => 301], 'The clock skew is 0 to 300 seconds.'];
    }

    public function testSettingsAtTheirBoundsHold(): void
    {
        $least = new MicrosoftSettings('a', prompt: null, attemptLifetime: 60, clockSkew: 0);
        $most = new MicrosoftSettings(str_repeat('a', 255), prompt: 'login', attemptLifetime: 3600, clockSkew: 300);
        $default = new MicrosoftSettings('a');

        self::assertSame([null, 60, 0], [$least->prompt, $least->attemptLifetime, $least->clockSkew]);
        self::assertSame(['login', 3600, 300], [$most->prompt, $most->attemptLifetime, $most->clockSkew]);
        self::assertSame(['common', false, 'select_account', 600, 60], [$default->tenant, $default->requestProfile, $default->prompt, $default->attemptLifetime, $default->clockSkew]);
        self::assertSame('consent', new MicrosoftSettings('a', prompt: 'consent')->prompt);
    }

    private function claims(bool $names = false): MicrosoftClaims
    {
        return new MicrosoftClaims(new MicrosoftSettings('a-client-id', requestProfile: $names));
    }
}
