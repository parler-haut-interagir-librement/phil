<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Tests\Unit\Application;

use Closure;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderDiscordBundle\Application\DiscordProfile;
use Phil\IdentityProviderDiscordBundle\Application\DiscordRedirect;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSettings;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSignIn;
use Phil\IdentityProviderDiscordBundle\Application\Exception\DiscordUnreachable;
use Phil\IdentityProviderDiscordBundle\Application\SignInAttempt;
use Phil\IdentityProviderDiscordBundle\Application\SignInAttempts;
use Phil\IdentityProviderDiscordBundle\Infrastructure\Federation\DiscordProvider;
use Phil\IdentityProviderDiscordBundle\Infrastructure\Http\SafeDiscordApi;
use Phil\IdentityProviderDiscordBundle\Tests\Fixture\RecordingLogger;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A sign-in against a local Discord, without a network: its host names are pinned to public addresses.
 */
#[CoversClass(DiscordSignIn::class)]
#[CoversClass(DiscordProvider::class)]
#[CoversClass(DiscordRedirect::class)]
#[CoversClass(DiscordProfile::class)]
#[CoversClass(DiscordUnreachable::class)]
#[CoversClass(SignInAttempt::class)]
#[CoversClass(SafeDiscordApi::class)]
final class DiscordSignInTest extends TestCase
{
    private const string CALLBACK = 'https://example.com/login/with/discord/callback';

    private const array USER = ['id' => '80351110224678912', 'username' => 'ada', 'global_name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'verified' => true];

    private MockClock $clock;

    private Session $session;

    private RecordingLogger $logger;

    /** @var list<array{method: string, url: string, headers: list<string>, body: string, redirects: mixed}> */
    private array $requests = [];

    /** @var list<MockResponse|Closure(): MockResponse> */
    private array $answers = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-31 12:00:00');
        $this->session = new Session(new MockArraySessionStorage());
        $this->logger = new RecordingLogger();
    }

    public function testTheProviderIsNamed(): void
    {
        self::assertSame('discord', $this->provider()->name());
        self::assertSame('Discord', $this->provider()->label());
    }

    public function testTheAuthorizationRequestCarriesAStateAndAPkceChallenge(): void
    {
        $start = $this->provider()->start($this->request(), self::CALLBACK);
        self::assertInstanceOf(RedirectResponse::class, $start->response);
        [$address, $query] = explode('?', $start->response->getTargetUrl(), 2);
        parse_str($query, $sent);

        self::assertSame(DiscordSettings::AUTHORIZATION_ENDPOINT, $address);
        self::assertStringNotContainsString('+', $query);
        $held = $this->session->get(SignInAttempts::PREFIX.$start->state);
        self::assertIsArray($held);
        self::assertIsString($held['code_verifier']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $start->state);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $held['code_verifier']);
        self::assertNotSame($start->state, $held['code_verifier']);
        self::assertSame(self::CALLBACK, $held['redirect_uri']);
        self::assertSame($this->clock->now()->getTimestamp(), $held['started_at']);
        self::assertSame([
            'response_type' => 'code',
            'client_id' => '157730590492196864',
            'redirect_uri' => self::CALLBACK,
            'scope' => 'identify email',
            'state' => $start->state,
            'code_challenge' => sodium_bin2base64(hash('sha256', $held['code_verifier'], true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            'code_challenge_method' => 'S256',
        ], $sent);
    }

    public function testTheCodeIsExchangedWithTheVerifierAndTheProfileRead(): void
    {
        $provider = $this->provider();
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $held = $this->session->get(SignInAttempts::PREFIX.$state);
        self::assertIsArray($held);
        $this->answers = [self::answer(['access_token' => 'a-token', 'token_type' => 'bearer']), self::answer(self::USER)];

        $identity = $provider->finish($this->request(['state' => $state, 'code' => 'a code']), 'ignored');

        self::assertSame(['discord', '80351110224678912', 'ada@example.com', false, null], [$identity->provider, $identity->subject, $identity->email, $identity->emailVerified, $identity->displayName]);
        self::assertSame([], $this->session->all());
        self::assertSame([], $this->logger->records);
        self::assertCount(2, $this->requests);

        [$token, $profile] = $this->requests;
        self::assertSame(['POST', DiscordSettings::TOKEN_ENDPOINT], [$token['method'], $token['url']]);
        self::assertContains('Content-Type: application/x-www-form-urlencoded', $token['headers']);
        parse_str($token['body'], $body);
        self::assertSame(['grant_type' => 'authorization_code', 'code' => 'a code', 'redirect_uri' => self::CALLBACK, 'code_verifier' => $held['code_verifier']], $body);
        self::assertContains('Authorization: Basic '.base64_encode('157730590492196864:a%20test%20secret'), $token['headers']);
        self::assertContains('Accept: application/json', $token['headers']);
        self::assertSame(['GET', DiscordSettings::PROFILE_ENDPOINT, ''], [$profile['method'], $profile['url'], $profile['body']]);
        self::assertContains('Authorization: Bearer a-token', $profile['headers']);
        self::assertContains('User-Agent: DiscordBot (https://ph-il.ca, 0.1)', $profile['headers']);
        self::assertSame(0, $profile['redirects']);
    }

    public function testAnAnswerIsTakenOnce(): void
    {
        $provider = $this->provider();
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $this->answers = [self::answer(['access_token' => 'a-token']), self::answer(self::USER)];
        $provider->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK);

        $this->refused(['state' => $state, 'code' => 'c'], 'no sign-in waits for this state');
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('badReturns')]
    public function testAReturnThatDoesNotHoldIsRefusedWithoutACall(array $query, string $cause, int $later = 0): void
    {
        $state = $this->provider()->start($this->request(), self::CALLBACK)->state;
        $this->clock->sleep($later);
        $this->refused(array_map(static fn (mixed $value): mixed => '%state%' === $value ? $state : $value, $query), $cause);
        self::assertSame([], $this->requests);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: int}>
     */
    public static function badReturns(): iterable
    {
        yield 'no state' => [['code' => 'c'], 'no sign-in waits for this state'];
        yield 'an empty state' => [['state' => '', 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'a list for a state' => [['state' => ['%state%'], 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'another state' => [['state' => 'guess', 'code' => 'c'], 'no sign-in waits for this state'];
        yield 'an error' => [['state' => '%state%', 'error' => 'access_denied', 'code' => 'c'], 'Discord answered with an error'];
        yield 'the answer of another provider' => [['state' => '%state%', 'code' => 'c', 'iss' => 'https://accounts.example.com'], 'the answer does not come from Discord'];
        yield 'an answer that names nobody' => [['state' => '%state%', 'code' => 'c', 'iss' => null], 'the answer does not come from Discord'];
        yield 'no code' => [['state' => '%state%'], 'the answer has no code'];
        yield 'an empty code' => [['state' => '%state%', 'code' => ''], 'the answer has no code'];
        yield 'a list for a code' => [['state' => '%state%', 'code' => ['c']], 'the answer has no code'];
        yield 'too late' => [['state' => '%state%', 'code' => 'c'], 'the sign-in waited too long', 601];
    }

    public function testAnAnswerAtTheLastSecondHolds(): void
    {
        $provider = $this->provider();
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $this->clock->sleep(600);
        $this->answers = [self::answer(['access_token' => 'a-token']), self::answer(self::USER)];

        self::assertSame('80351110224678912', $provider->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->subject);
    }

    /**
     * @param list<MockResponse> $answers
     */
    #[DataProvider('badAnswers')]
    public function testAnAnswerOfDiscordThatCannotBeReadIsRefused(array $answers, string $cause): void
    {
        $state = $this->provider()->start($this->request(), self::CALLBACK)->state;
        $this->answers = $answers;
        $this->refused(['state' => $state, 'code' => 'secret-code'], $cause);
        self::assertStringNotContainsString('secret', (string) json_encode($this->logger->records));
        self::assertCount(\count($answers), $this->requests);
    }

    /**
     * @return iterable<string, array{list<MockResponse>, string}>
     */
    public static function badAnswers(): iterable
    {
        yield 'a refused code' => [[self::answer(['error' => 'invalid_grant', 'access_token' => 'secret'], 400)], 'Discord answered with the status 400'];
        yield 'another success' => [[self::answer(['access_token' => 'secret'], 201)], 'Discord answered with the status 201'];
        yield 'a redirect' => [[new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: https://example.net/']])], 'Discord could not be read'];
        yield 'not JSON' => [[new MockResponse('secret', ['response_headers' => ['content-type: application/json']])], 'Discord gave an answer that is not JSON'];
        yield 'not an object' => [[new MockResponse('"secret"', ['response_headers' => ['content-type: application/json']])], 'Discord gave an answer that is not an object'];
        yield 'no token' => [[self::answer(['token_type' => 'secret'])], 'the token endpoint gave no access token'];
        yield 'a list for a token' => [[self::answer(['access_token' => ['secret']])], 'the token endpoint gave no access token'];
        yield 'a token with a line break' => [[self::answer(['access_token' => "secret\r\nX: y"])], 'the token endpoint gave no access token'];
        yield 'a line break at the end' => [[self::answer(['access_token' => "secret\n"])], 'the token endpoint gave no access token'];
        yield 'a space first' => [[self::answer(['access_token' => ' secret'])], 'the token endpoint gave no access token'];
        yield 'a refused token' => [[self::answer(['access_token' => 'secret']), self::answer([], 401)], 'Discord answered with the status 401'];
    }

    public function testAnAnswerIsReadSixteenLevelsDeepAtMost(): void
    {
        $nested = 'x';

        for ($level = 3; $level <= 16; ++$level) {
            $nested = [$nested];
        }

        $provider = $this->provider();
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $this->answers = [self::answer(['access_token' => 'a-token', 'more' => $nested]), self::answer(self::USER)];
        self::assertSame('ada@example.com', $provider->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->email);

        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $this->answers = [self::answer(['access_token' => 'a-token', 'more' => [$nested]])];
        $this->refused(['state' => $state, 'code' => 'c'], 'Discord gave an answer that is not JSON');
    }

    public function testARefusedReturnNeedsNoLogger(): void
    {
        $this->expectExceptionObject(Refused::because('external.failed'));
        $this->provider(logging: false)->finish($this->request(), self::CALLBACK);
    }

    public function testTheStateIsReadAsItCame(): void
    {
        self::assertSame('s', $this->provider()->state($this->request(['state' => 's'])));
        self::assertNull($this->provider()->state($this->request(['state' => ['s']])));
        self::assertNull($this->provider()->state($this->request()));
    }

    public function testTheClientIsReset(): void
    {
        $http = new class extends MockHttpClient {
            public int $resets = 0;

            public function reset(): void
            {
                ++$this->resets;
                parent::reset();
            }
        };
        new SafeDiscordApi(new SafeHttpClient($http), '157730590492196864', 'a test secret')->reset();

        self::assertSame(1, $http->resets);
    }

    public function testTheAnswersAreBounded(): void
    {
        $limits = SafeDiscordApi::limits();

        self::assertSame([5.0, 10.0, 65_536, 0], [$limits->timeout, $limits->maxDuration, $limits->maxBytes, $limits->maxRedirects]);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function refused(array $query, string $cause): void
    {
        try {
            $this->provider()->finish($this->request($query), self::CALLBACK);
            self::fail('The return was accepted.');
        } catch (Refused $refused) {
            self::assertSame(['external.failed'], $refused->reasons);
        }

        self::assertStringContainsString($cause, (string) json_encode($this->logger->records));
    }

    private function provider(bool $logging = true): DiscordProvider
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            /** @var array{headers: list<string>, body?: string, max_redirects?: mixed} $options */
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $options['headers'], 'body' => $options['body'] ?? '', 'redirects' => $options['max_redirects'] ?? null];
            $answer = array_shift($this->answers);

            return $answer instanceof Closure ? $answer() : ($answer ?? new MockResponse('', ['http_code' => 500]));
        });
        $settings = new DiscordSettings('157730590492196864');
        $client = new SafeHttpClient($http, SafeDiscordApi::limits(), ['discord.com' => '93.184.215.14']);

        return new DiscordProvider(new DiscordSignIn(new SafeDiscordApi($client, '157730590492196864', 'a test secret'), $settings, new DiscordProfile($settings), new SignInAttempts(), $this->clock, $logging ? $this->logger : null));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function request(array $query = []): Request
    {
        $request = new Request($query + ['iss' => 'https://discord.com']);
        $request->setSession($this->session);

        return $request;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function answer(array $body, int $status = 200): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['http_code' => $status, 'response_headers' => ['content-type: application/json']]);
    }
}
