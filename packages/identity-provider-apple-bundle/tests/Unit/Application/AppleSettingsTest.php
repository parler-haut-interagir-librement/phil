<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppleSettings::class)]
final class AppleSettingsTest extends TestCase
{
    public function testTheDefaultsAskForTheNameAndTheAddress(): void
    {
        $settings = new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID);

        self::assertSame(['name', 'email'], $settings->scopes);
        self::assertSame('name email', $settings->scope());
        self::assertTrue($settings->asksName());
        self::assertSame(60, $settings->clockSkew);
        self::assertSame(600, $settings->attemptLifetime);
    }

    public function testTheScopesMayBeNarrowed(): void
    {
        $email = new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, ['email']);
        $none = new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, []);

        self::assertSame('email', $email->scope());
        self::assertFalse($email->asksName());
        self::assertNull($none->scope());
        self::assertFalse($none->asksName());
    }

    public function testTheBoundsAreAccepted(): void
    {
        $low = new AppleSettings(str_repeat('a', 255), '0000000000', 'ZZZZZZZZZZ', ['email', 'name'], 0, 60);
        $high = new AppleSettings('a', FakeApple::TEAM_ID, FakeApple::KEY_ID, ['name'], 300, 3600);

        self::assertSame(0, $low->clockSkew);
        self::assertSame('email name', $low->scope());
        self::assertSame(3600, $high->attemptLifetime);
    }

    /**
     * @param list<string> $scopes
     */
    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRefused(string $servicesId, string $teamId, string $keyId, array $scopes, int $clockSkew, int $attemptLifetime, string $message): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($message));

        new AppleSettings($servicesId, $teamId, $keyId, $scopes, $clockSkew, $attemptLifetime);
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>, int, int, string}>
     */
    public static function invalidSettings(): iterable
    {
        $id = 'The Services ID is 1 to 255 printable ASCII characters.';
        $apple = 'The team ID and the key ID are ten uppercase letters or digits.';
        $scopes = 'The scopes are "name" and "email", each once at most.';

        yield 'an empty Services ID' => ['', FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 600, $id];
        yield 'a Services ID too long' => [str_repeat('a', 256), FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 600, $id];
        yield 'a Services ID with a space' => ['com.example web', FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 600, $id];
        yield 'a Services ID with a line break after it' => [FakeApple::SERVICES_ID."\n", FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 600, $id];
        yield 'a team ID too short' => [FakeApple::SERVICES_ID, 'ABCDE1234', FakeApple::KEY_ID, [], 60, 600, $apple];
        yield 'a team ID in lowercase' => [FakeApple::SERVICES_ID, 'abcde12345', FakeApple::KEY_ID, [], 60, 600, $apple];
        yield 'a team ID too long' => [FakeApple::SERVICES_ID, 'ABCDE123456', FakeApple::KEY_ID, [], 60, 600, $apple];
        yield 'a key ID too short' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, 'FGHIJ6789', [], 60, 600, $apple];
        yield 'a key ID with a line break' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, "FGHIJ67890\n", [], 60, 600, $apple];
        yield 'an unknown scope' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, ['openid'], 60, 600, $scopes];
        yield 'a scope twice' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, ['name', 'name'], 60, 600, $scopes];
        yield 'a negative skew' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, [], -1, 600, 'The clock skew is 0 to 300 seconds.'];
        yield 'a skew too long' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 301, 600, 'The clock skew is 0 to 300 seconds.'];
        yield 'an attempt too short' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 59, 'A sign-in waits 60 to 3600 seconds for its answer.'];
        yield 'an attempt too long' => [FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, [], 60, 3601, 'A sign-in waits 60 to 3600 seconds for its answer.'];
    }

    public function testAppleIsTheAuthorityOfItsRelayAndOfItsMail(): void
    {
        self::assertSame(['privaterelay.appleid.com', 'icloud.com', 'me.com', 'mac.com'], AppleSettings::AUTHORITATIVE_DOMAINS);
        self::assertSame('https://appleid.apple.com/auth/keys', AppleSettings::KEYS_URL);
    }
}
