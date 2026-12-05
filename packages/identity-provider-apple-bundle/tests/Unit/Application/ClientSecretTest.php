<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Override;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\ClientSecret;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ClientSecret::class)]
final class ClientSecretTest extends TestCase
{
    public function testTheSecretIsAJwtTheTeamSignsForFiveMinutes(): void
    {
        $secret = $this->secret()->secret();
        [$header, $payload, $signature] = explode('.', $secret);

        self::assertSame('{"alg":"ES256","kid":"FGHIJ67890"}', sodium_base642bin($header, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING));
        self::assertSame(
            '{"iss":"ABCDE12345","iat":1795176000,"exp":1795176300,"aud":"https://appleid.apple.com","sub":"com.example.web"}',
            sodium_base642bin($payload, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
        );
        self::assertTrue(FakeApple::teamKeySigned($header.'.'.$payload, sodium_base642bin($signature, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)));
    }

    public function testTheSecretIsMadeAgainForEachRequest(): void
    {
        $clock = new MockClock('@'.FakeApple::NOW);
        $secret = $this->secret($clock);
        $first = $secret->secret();
        $clock->sleep(120);
        [, $payload] = explode('.', $secret->secret());

        self::assertNotSame(explode('.', $first)[1], $payload);
        self::assertStringContainsString('"iat":1795176120,"exp":1795176420', sodium_base642bin($payload, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING));
    }

    public function testTheSecretGoesInTheBodyOfTheRequest(): void
    {
        $options = $this->secret()->authenticate(FakeApple::SERVICES_ID, FakeApple::TOKEN, ['body' => ['client_id' => FakeApple::SERVICES_ID, 'code' => 'c'], 'max_redirects' => 0]);

        self::assertSame(0, $options['max_redirects']);
        self::assertIsArray($options['body']);
        self::assertSame(['client_id', 'code', 'client_secret'], array_keys($options['body']));
        self::assertSame('c', $options['body']['code']);
        self::assertIsString($options['body']['client_secret']);
        self::assertCount(3, explode('.', $options['body']['client_secret']));
    }

    public function testABodyThatIsNotAFormBecomesOne(): void
    {
        $options = $this->secret()->authenticate(FakeApple::SERVICES_ID, FakeApple::TOKEN, ['body' => 'raw']);

        self::assertIsArray($options['body']);
        self::assertSame(['client_secret'], array_keys($options['body']));

        $body = $this->secret()->authenticate(FakeApple::SERVICES_ID, FakeApple::TOKEN, [])['body'] ?? null;

        self::assertIsArray($body);
        self::assertSame(['client_secret'], array_keys($body));
    }

    public function testTheMethodIsTheSecretInTheBody(): void
    {
        self::assertSame('client_secret_post', $this->secret()->getMethod());
    }

    public function testASignatureOfAnotherLengthIsRefused(): void
    {
        $key = new class implements TeamKeyInterface {
            #[Override]
            public function sign(string $input): string
            {
                return str_repeat("\x01", 63);
            }
        };

        $this->expectExceptionObject(TeamKeyUnusable::signature());
        new ClientSecret(new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID), $key, new MockClock('@'.FakeApple::NOW))->secret();
    }

    private function secret(?MockClock $clock = null): ClientSecret
    {
        return new ClientSecret(
            new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID),
            new PemTeamKey(FakeApple::teamKey()),
            $clock ?? new MockClock('@'.FakeApple::NOW),
        );
    }
}
