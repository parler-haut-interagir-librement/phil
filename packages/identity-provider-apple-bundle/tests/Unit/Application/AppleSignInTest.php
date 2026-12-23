<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Override;
use Phil\IdentityProviderAppleBundle\Application\AppleRedirect;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleSignIn;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Phil\IdentityProviderAppleBundle\Application\SignInAttempts;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\RefusingPool;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\SignInHarness;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

#[CoversClass(AppleSignIn::class)]
#[CoversClass(AppleRedirect::class)]
final class AppleSignInTest extends TestCase
{
    public function testTheAuthorizationRequestAsksForAPostWithAStateAndANonce(): void
    {
        $harness = new SignInHarness();
        $redirect = $harness->signIn->start(null, SignInHarness::CALLBACK);

        self::assertStringStartsWith('https://appleid.apple.com/auth/authorize?response_type=code&response_mode=form_post&client_id=com.example.web&redirect_uri=https%3A%2F%2Fexample.com%2Flogin%2Fwith%2Fapple%2Fcallback&scope=name%20email&state=', $redirect->url);
        parse_str(substr($redirect->url, (int) strpos($redirect->url, '?') + 1), $parameters);

        self::assertSame(['response_type', 'response_mode', 'client_id', 'redirect_uri', 'scope', 'state', 'nonce'], array_keys($parameters));

        foreach ([$parameters['state'], $parameters['nonce'], $redirect->browser] as $random) {
            self::assertIsString($random);
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $random);
        }

        self::assertSame($parameters['state'], $redirect->state);
        self::assertNotSame($parameters['state'], $parameters['nonce']);
        self::assertNotSame($parameters['state'], $redirect->browser);
        self::assertIsString($parameters['state']);
        $held = $harness->pool->getItem(SignInAttempts::PREFIX.hash('sha256', $parameters['state']))->get();
        self::assertSame(['nonce' => $parameters['nonce'], 'redirect_uri' => SignInHarness::CALLBACK, 'started_at' => FakeApple::NOW, 'browser' => hash('sha256', $redirect->browser)], $held);
    }

    public function testAWellFormedBrowserCookieIsKeptAndAnyOtherReplaced(): void
    {
        $harness = new SignInHarness();
        $cookie = str_repeat('a', 43);

        self::assertSame($cookie, $harness->start($cookie)[1]);
        self::assertNotSame($cookie.'b', $harness->start($cookie.'b')[1]);
        self::assertNotSame('a+'.substr($cookie, 2), $harness->start('a+'.substr($cookie, 2))[1]);
        self::assertNotSame($cookie."\n", $harness->start($cookie."\n")[1]);
    }

    public function testNoScopeIsSentWhenNoneIsAskedFor(): void
    {
        [$parameters] = new SignInHarness(new AppleSettings(FakeApple::SERVICES_ID, FakeApple::TEAM_ID, FakeApple::KEY_ID, []))->start();

        self::assertArrayNotHasKey('scope', $parameters);
        self::assertSame('form_post', $parameters['response_mode']);
    }

    public function testAnAuthorizationEndpointWithAQueryKeepsIt(): void
    {
        $harness = new SignInHarness();
        $harness->apple->answers[FakeApple::DISCOVERY] = $this->discovery(['authorization_endpoint' => 'https://appleid.apple.com/auth/authorize?flow=x']);

        self::assertStringStartsWith('https://appleid.apple.com/auth/authorize?flow=x&response_type=code&', $harness->signIn->start(null, SignInHarness::CALLBACK)->url);
    }

    public function testAnAuthorizationEndpointThatIsNotAnAddressStopsTheStart(): void
    {
        $harness = new SignInHarness();
        $harness->apple->answers[FakeApple::DISCOVERY] = $this->discovery(['authorization_endpoint' => 'https://exa mple.com/auth']);

        try {
            $harness->signIn->start(null, SignInHarness::CALLBACK);
            self::fail('The start went on.');
        } catch (AuthenticationException $authenticationException) {
            self::assertSame('Apple announces an authorization endpoint that is not an address.', $authenticationException->getMessage());
            self::assertNotNull($authenticationException->getPrevious());
        }

        self::assertSame([], $harness->pool->getValues());
    }

    public function testAnAttemptThePoolDoesNotKeepStopsTheStart(): void
    {
        $harness = new SignInHarness(pool: new RefusingPool());

        $this->expectExceptionObject(new AuthenticationException('The sign-in attempt could not be kept.'));
        $harness->signIn->start(null, SignInHarness::CALLBACK);
    }

    public function testTheIdentityAppleVouchesForIsRead(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();

        $identity = $harness->signIn->finish($answer['browser'], ['state' => $answer['state'], 'code' => 'c0de', 'user' => '{"name":{"firstName":"Ada","lastName":"Lovelace"}}']);

        self::assertSame(FakeApple::SUBJECT, $identity->subject);
        self::assertSame('x7k2q9@privaterelay.appleid.com', $identity->email);
        self::assertTrue($identity->emailVerified);
        self::assertSame('Ada Lovelace', $identity->displayName);
        self::assertSame([], $harness->logger->records);

        $exchange = $harness->apple->requestsTo(FakeApple::TOKEN);
        self::assertCount(1, $exchange);
        self::assertSame('POST', $exchange[0]['method']);
        parse_str($exchange[0]['body'], $body);
        self::assertSame(['client_id', 'grant_type', 'code', 'redirect_uri', 'client_secret'], array_keys($body));
        self::assertSame(['client_id' => FakeApple::SERVICES_ID, 'grant_type' => 'authorization_code', 'code' => 'c0de', 'redirect_uri' => SignInHarness::CALLBACK], \array_slice($body, 0, 4));
        self::assertIsString($body['client_secret']);
        [$header, $payload, $signature] = explode('.', $body['client_secret']);
        self::assertTrue(FakeApple::teamKeySigned($header.'.'.$payload, sodium_base642bin($signature, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING)));
    }

    public function testAnAnswerIsTakenOnce(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $fields = ['state' => $answer['state'], 'code' => 'c'];
        $harness->signIn->finish($answer['browser'], $fields);

        $this->expectExceptionObject(Refused::because('external.failed'));
        $harness->signIn->finish($answer['browser'], $fields);
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('unansweredFields')]
    public function testAnAnswerWithoutItsAttemptIsRefused(array $fields, string $cause): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $this->assertRefused($harness, $answer['browser'], $fields, $cause);
        self::assertSame([], $harness->apple->requestsTo(FakeApple::TOKEN));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function unansweredFields(): iterable
    {
        yield 'no state' => [['code' => 'c'], 'no sign-in waits for this state'];
        yield 'an empty state' => [['state' => '', 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'a state that is not a string' => [['state' => ['a'], 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'another state' => [['state' => 'other', 'code' => 'c'], 'no sign-in waits for this state'];
    }

    public function testAnAttemptMayWaitItsLifetimeAndNoMore(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith(['iat' => FakeApple::NOW + 600, 'exp' => FakeApple::NOW + 1200]);
        $harness->clock->sleep(600);
        self::assertSame(FakeApple::SUBJECT, $harness->signIn->finish($answer['browser'], ['state' => $answer['state'], 'code' => 'c'])->subject);

        $late = new SignInHarness();
        $answer = $late->answerWith();
        $late->clock->sleep(601);
        $this->assertRefused($late, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'the sign-in waited too long');
    }

    public function testAnAnswerThatCameBackToAnotherBrowserIsRefused(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $this->assertRefused($harness, str_repeat('b', 43), ['state' => $answer['state'], 'code' => 'c'], 'the answer came back to another browser');

        $answer = $harness->answerWith();
        $this->assertRefused($harness, null, ['state' => $answer['state'], 'code' => 'c'], 'the answer came back to another browser');
        self::assertSame([], $harness->apple->requestsTo(FakeApple::TOKEN));
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('refusedAnswers')]
    public function testAnAnswerThatDoesNotHoldIsRefused(array $fields, string $cause): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state']] + $fields, $cause);
        self::assertSame([], $harness->apple->requestsTo(FakeApple::TOKEN));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedAnswers(): iterable
    {
        yield 'an error' => [['error' => 'user_cancelled_authorize', 'code' => 'c'], 'Apple answered with an error'];
        yield 'an empty error' => [['error' => null, 'code' => 'c'], 'Apple answered with an error'];
        yield 'no code' => [[], 'the answer has no code'];
        yield 'an empty code' => [['code' => ''], 'the answer has no code'];
        yield 'a code that is not a string' => [['code' => ['c']], 'the answer has no code'];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('refusedTokens')]
    public function testAnIdTokenThatDoesNotHoldIsRefused(array $claims, string $cause): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith($claims);
        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], $cause);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedTokens(): iterable
    {
        yield 'another issuer' => [['iss' => 'https://accounts.google.com'], 'Invalid ID token: "Unknown issuer."'];
        yield 'another audience' => [['aud' => 'com.example.other'], 'Invalid ID token: "Bad audience."'];
        yield 'expired' => [['exp' => FakeApple::NOW - 61], 'Invalid ID token: "The token expired."'];
        yield 'another nonce' => [['nonce' => 'other'], 'ID token nonce does not match.'];
    }

    public function testAnIdTokenWithinTheClockSkewIsAccepted(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith(['exp' => FakeApple::NOW - 60]);

        self::assertSame(FakeApple::SUBJECT, $harness->signIn->finish($answer['browser'], ['state' => $answer['state'], 'code' => 'c'])->subject);
    }

    public function testAnIdTokenAppleDidNotSignIsRefused(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $harness->apple->idToken = FakeApple::sign(FakeApple::claims($answer['nonce']), otherKey: true);

        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'The signature of the token does not hold.');
    }

    public function testKeysThatCannotBeReadRefuseTheSignIn(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $harness->apple->answers[FakeApple::KEYS] = FakeApple::json('{}', 500);

        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], "Apple's signing keys could not be read.");
    }

    public function testATokenEndpointWithoutAnIdTokenIsRefused(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $harness->apple->idToken = null;

        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'The token endpoint answered without an ID token.');

        $answer = $harness->answerWith();
        $harness->apple->idToken = '';
        $harness->apple->answers[FakeApple::TOKEN] = FakeApple::json('{"id_token":""}');
        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'The token endpoint answered without an ID token.');
    }

    public function testATokenEndpointThatRefusesTheCodeIsRefused(): void
    {
        $harness = new SignInHarness();
        $answer = $harness->answerWith();
        $harness->apple->answers[FakeApple::TOKEN] = FakeApple::json('{"error":"invalid_grant"}', 400);

        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'The OIDC token endpoint request failed: "HTTP/1.1 400 returned for "https://appleid.apple.com/auth/token"."');
    }

    public function testATeamKeyThatCannotSignIsRefused(): void
    {
        $key = new class implements TeamKeyInterface {
            #[Override]
            public function sign(string $input): string
            {
                throw TeamKeyUnusable::key();
            }
        };
        $harness = new SignInHarness(teamKey: $key);
        $answer = $harness->answerWith();

        $this->assertRefused($harness, $answer['browser'], ['state' => $answer['state'], 'code' => 'c'], 'The team key is not an ECDSA private key on the P-256 curve.');
    }

    public function testARefusalIsNotLoggedWithoutALogger(): void
    {
        $harness = new SignInHarness(logging: false);

        try {
            $harness->signIn->finish(null, []);
            self::fail('The answer was accepted.');
        } catch (Refused $refused) {
            self::assertSame(['external.failed'], $refused->reasons);
        }

        self::assertSame([], $harness->logger->records);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function assertRefused(SignInHarness $harness, ?string $browser, array $fields, string $cause): void
    {
        $harness->logger->records = [];

        try {
            $harness->signIn->finish($browser, $fields);
            self::fail('The answer was accepted.');
        } catch (Refused $refused) {
            self::assertSame(['external.failed'], $refused->reasons);
        }

        self::assertSame([['level' => 'info', 'message' => 'A sign-in with Apple was refused: '.$cause.'.']], $harness->logger->records);
    }

    /**
     * @param array<string, string> $overrides
     */
    private function discovery(array $overrides): MockResponse
    {
        return FakeApple::json((string) json_encode($overrides + (array) json_decode(FakeApple::fixture('apple-openid-configuration.json'), true)));
    }
}
