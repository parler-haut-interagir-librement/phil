<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\AppleClaims;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppleClaims::class)]
final class AppleClaimsTest extends TestCase
{
    public function testTheIdentityIsTheSubjectTheAddressAndTheName(): void
    {
        $identity = $this->claims()->identity(FakeApple::claims('n'), '{"name":{"firstName":"Ada","lastName":"Lovelace"},"email":"other@example.com"}');

        self::assertSame('apple', $identity->provider);
        self::assertSame(FakeApple::SUBJECT, $identity->subject);
        self::assertSame('x7k2q9@privaterelay.appleid.com', $identity->email);
        self::assertTrue($identity->emailVerified);
        self::assertSame('Ada Lovelace', $identity->displayName);
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('addresses')]
    public function testAnAddressIsVerifiedOnlyWhenAppleIsItsAuthority(array $claims, ?string $email, bool $verified): void
    {
        $identity = $this->claims()->identity(FakeApple::claims('n', $claims));

        self::assertSame($email, $identity->email);
        self::assertSame($verified, $identity->emailVerified);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'the private relay' => [[], 'x7k2q9@privaterelay.appleid.com', true];
        yield 'iCloud, verified as a boolean' => [['email' => 'ada@icloud.com', 'email_verified' => true], 'ada@icloud.com', true];
        yield 'me.com in uppercase' => [['email' => 'ada@ME.COM'], 'ada@ME.COM', true];
        yield 'mac.com' => [['email' => 'ada@mac.com'], 'ada@mac.com', true];
        yield 'another domain' => [['email' => 'ada@example.com'], 'ada@example.com', false];
        yield 'a domain that ends like Apple’s' => [['email' => 'ada@evilicloud.com'], 'ada@evilicloud.com', false];
        yield 'not verified' => [['email_verified' => 'false'], 'x7k2q9@privaterelay.appleid.com', false];
        yield 'verified as a number' => [['email_verified' => 1], 'x7k2q9@privaterelay.appleid.com', false];
        yield 'no verification' => [['email_verified' => null], 'x7k2q9@privaterelay.appleid.com', false];
        yield 'no address' => [['email' => null], null, false];
        yield 'not an address' => [['email' => 'ada'], null, false];
        yield 'two at signs' => [['email' => 'a@b@icloud.com'], null, false];
        yield 'a space' => [['email' => 'a da@icloud.com'], null, false];
        yield 'a line break after it' => [['email' => "ada@icloud.com\n"], null, false];
        yield 'an address of 254 bytes' => [['email' => str_repeat('a', 243).'@icloud.com'], str_repeat('a', 243).'@icloud.com', true];
        yield 'an address too long' => [['email' => str_repeat('a', 244).'@icloud.com'], null, false];
        yield 'a number' => [['email' => 7], null, false];
    }

    #[DataProvider('names')]
    public function testTheNameComesFromTheFirstAnswerCleaned(mixed $user, ?string $name): void
    {
        self::assertSame($name, $this->claims()->identity(FakeApple::claims('n'), $user)->displayName);
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function names(): iterable
    {
        yield 'no user' => [null, null];
        yield 'not a string' => [['name' => ['firstName' => 'Ada']], null];
        yield 'not JSON' => ['{name', null];
        yield 'four levels' => ['{"name":{"firstName":{"a":"b"},"lastName":"Lovelace"}}', 'Lovelace'];
        yield 'too deep' => ['{"name":{"firstName":{"a":{"b":"c"}},"lastName":"Lovelace"}}', null];
        yield 'not an object' => ['"Ada"', null];
        yield 'no name' => ['{"email":"a@b.c"}', null];
        yield 'a name that is not an object' => ['{"name":"Ada"}', null];
        yield 'the first name only' => ['{"name":{"firstName":"Ada"}}', 'Ada'];
        yield 'the last name only' => ['{"name":{"lastName":"Lovelace"}}', 'Lovelace'];
        yield 'a last name that is not a string' => ['{"name":{"firstName":"Ada","lastName":7}}', 'Ada'];
        yield 'empty names' => ['{"name":{"firstName":"","lastName":" "}}', null];
        yield 'control and format characters' => ["{\"name\":{\"firstName\":\"Ada\\u0000\u{200b}\",\"lastName\":\"\\tLovelace\\n\"}}", 'Ada Lovelace'];
        yield 'a name of 200 characters' => ['{"name":{"firstName":"'.str_repeat('é', 200).'"}}', str_repeat('é', 200)];
        yield 'a name too long' => ['{"name":{"firstName":"'.str_repeat('é', 150).'","lastName":"'.str_repeat('à', 150).'"}}', str_repeat('é', 150).' '.str_repeat('à', 49)];
        yield 'a field of 4 KiB' => ['{"name":{"firstName":"'.str_repeat('a', 4096 - 25).'"}}', str_repeat('a', 200)];
        yield 'a field too long' => ['{"name":{"firstName":"'.str_repeat('a', 4096 - 24).'"}}', null];
    }

    public function testTheNameIsNotReadWhenItWasNotAskedFor(): void
    {
        $claims = new AppleClaims(new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, ['email']));

        self::assertNull($claims->identity(FakeApple::claims('n'), '{"name":{"firstName":"Ada"}}')->displayName);
    }

    #[DataProvider('subjects')]
    public function testASubjectThatIsNotOneIsRefused(mixed $subject): void
    {
        $this->expectExceptionObject(Refused::because('external.failed'));

        $this->claims()->identity(['sub' => $subject] + FakeApple::claims('n'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function subjects(): iterable
    {
        yield 'none' => [null];
        yield 'a number' => [7];
        yield 'empty' => [''];
        yield 'a space' => ['a b'];
        yield 'a line break after it' => ["abc\n"];
        yield 'too long' => [str_repeat('a', 256)];
    }

    public function testASubjectOf255CharactersIsKept(): void
    {
        self::assertSame(str_repeat('a', 255), $this->claims()->identity(['sub' => str_repeat('a', 255)])->subject);
    }

    private function claims(): AppleClaims
    {
        return new AppleClaims(new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID));
    }
}
