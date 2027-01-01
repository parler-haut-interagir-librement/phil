<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderXBundle\Application\XProfile;
use Phil\IdentityProviderXBundle\Application\XSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(XProfile::class)]
#[CoversClass(XSettings::class)]
final class XProfileTest extends TestCase
{
    private const array USER = ['id' => '2244994945', 'name' => 'Ada Lovelace', 'username' => 'ada', 'confirmed_email' => 'ada@example.com'];

    #[DataProvider('subjects')]
    public function testAnIdentifierOutOfShapeIsRefused(mixed $id): void
    {
        $this->expectExceptionObject(Refused::because('external.failed'));
        $this->profile()->identity(['id' => $id] + self::USER);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function subjects(): iterable
    {
        yield 'none' => [null];
        yield 'empty' => [''];
        yield 'a number' => [12];
        yield 'a word' => ['12a'];
        yield 'letters first' => ['a12'];
        yield 'a line break' => ["12\n"];
        yield 'too long' => [str_repeat('1', 33)];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsKeptOnlyInShapeAndNeverVerified(mixed $address, ?string $kept): void
    {
        $identity = $this->profile()->identity(['confirmed_email' => $address] + self::USER);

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
        $user = ['name' => $name] + self::USER;

        self::assertNull($this->profile()->identity($user)->displayName);
        self::assertSame($kept, $this->profile(true)->identity($user)->displayName);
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

    #[DataProvider('settings')]
    public function testSettingsOutOfRangeAreRefused(string $clientId, int $lifetime): void
    {
        $this->expectException(InvalidArgumentException::class);
        new XSettings($clientId, attemptLifetime: $lifetime);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function settings(): iterable
    {
        yield 'no client ID' => ['', 600];
        yield 'too long a client ID' => [str_repeat('a', 256), 600];
        yield 'too short a wait' => ['a', 59];
        yield 'too long a wait' => ['a', 3601];
    }

    public function testSettingsAtTheirBoundsHold(): void
    {
        self::assertSame(60, new XSettings('a', attemptLifetime: 60)->attemptLifetime);
        self::assertSame(3600, new XSettings(str_repeat('a', 255), attemptLifetime: 3600)->attemptLifetime);
        self::assertSame([false, 600], [new XSettings('a')->requestProfile, new XSettings('a')->attemptLifetime]);
    }

    private function profile(bool $names = false): XProfile
    {
        return new XProfile(new XSettings('x-client-id', $names));
    }
}
