<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Tests\Unit\Application;

use Closure;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderFacebookBundle\Application\Exception\FacebookUnreachable;
use Phil\IdentityProviderFacebookBundle\Application\FacebookProfile;
use Phil\IdentityProviderFacebookBundle\Application\FacebookRedirect;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSettings;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSignIn;
use Phil\IdentityProviderFacebookBundle\Application\SignInAttempt;
use Phil\IdentityProviderFacebookBundle\Application\SignInAttempts;
use Phil\IdentityProviderFacebookBundle\Infrastructure\Federation\FacebookProvider;
use Phil\IdentityProviderFacebookBundle\Infrastructure\Http\SafeFacebookApi;
use Phil\IdentityProviderFacebookBundle\Tests\Fixture\RecordingLogger;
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
 * A sign-in against a local Facebook, without a network: its host names are pinned to public addresses.
 */
#[CoversClass(FacebookSignIn::class)]
#[CoversClass(FacebookProvider::class)]
#[CoversClass(FacebookRedirect::class)]
#[CoversClass(FacebookProfile::class)]
#[CoversClass(FacebookUnreachable::class)]
#[CoversClass(SignInAttempt::class)]
#[CoversClass(SafeFacebookApi::class)]
final class FacebookSignInTest extends TestCase
{
    private const string CALLBACK = 'https://example.com/login/with/facebook/callback';

    private const array USER = ['id' => '10160000000000001', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com'];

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
        self::assertSame('facebook', $this->provider()->name());
        self::assertSame('Facebook', $this->provider()->label());
    }

    public function testTheAuthorizationRequestCarriesAStateAndAPkceChallenge(): void
    {
        $start = $this->provider()->start($this->request(), self::CALLBACK);
        self::assertInstanceOf(RedirectResponse::class, $start->response);
        [$address, $query] = explode('?', $start->response->getTargetUrl(), 2);
        parse_str($query, $sent);

        self::assertSame(FacebookSettings::AUTHORIZATION_ENDPOINT, $address);
        self::assertStringNotContainsString('+', $query);
        $held = $this->session->get(SignInAttempts::PREFIX.$start->state);
        self::assertIsArray($held);
        self::assertIsString($held['code_verifier']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $start->state);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $held['code_verifier']);
        self::assertNotSame($start->state, $held['code_verifier']);
        self::assertSame(self::CALLBACK, $held['redirect_uri']);
        self::assertSame($this->clock->now()->getTimestamp(), $held['started_at']);
        self::assertIsString($sent['nonce']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $sent['nonce']);
        self::assertNotContains($sent['nonce'], [$start->state, $held['code_verifier']]);
        self::assertSame([
            'response_type' => 'code',
            'client_id' => '1234567890123456',
            'redirect_uri' => self::CALLBACK,
            'scope' => 'openid public_profile email',
            'state' => $start->state,
            'nonce' => $sent['nonce'],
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

        self::assertSame(['facebook', '10160000000000001', 'ada@example.com', false, null], [$identity->provider, $identity->subject, $identity->email, $identity->emailVerified, $identity->displayName]);
        self::assertSame([], $this->session->all());
        self::assertSame([], $this->logger->records);
        self::assertCount(2, $this->requests);

        [$token, $profile] = $this->requests;
        [$address, $query] = explode('?', $token['url'], 2);
        self::assertSame(['GET', FacebookSettings::TOKEN_ENDPOINT, ''], [$token['method'], $address, $token['body']]);
        parse_str($query, $body);
        self::assertSame(['client_id' => '1234567890123456', 'client_secret' => 'a test secret', 'code' => 'a code', 'redirect_uri' => self::CALLBACK, 'code_verifier' => $held['code_verifier']], $body);
        self::assertContains('Accept: application/json', $token['headers']);
        self::assertSame(['GET', FacebookSettings::PROFILE_ENDPOINT.'?fields=id%2Cemail&access_token=a-token&appsecret_proof='.hash_hmac('sha256', 'a-token', 'a test secret'), ''], [$profile['method'], $profile['url'], $profile['body']]);
        self::assertContains('User-Agent: PhilIdentityProviderFacebook/0.1', $profile['headers']);
        self::assertSame(0, $profile['redirects']);
    }

    public function testTheNameIsReadOnlyWhenAskedFor(): void
    {
        $provider = $this->provider(requestProfile: true);
        $state = $provider->start($this->request(), self::CALLBACK)->state;
        $this->answers = [self::answer(['access_token' => 'a-token']), self::answer(self::USER)];

        self::assertSame('Ada Lovelace', $provider->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->displayName);
        self::assertStringContainsString('?fields=id%2Cname%2Cemail&', $this->requests[1]['url']);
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
        yield 'an error' => [['state' => '%state%', 'error' => 'access_denied', 'code' => 'c'], 'Facebook answered with an error'];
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

        self::assertSame('10160000000000001', $provider->finish($this->request(['state' => $state, 'code' => 'c']), self::CALLBACK)->subject);
    }

    /**
     * @param list<MockResponse> $answers
     */
    #[DataProvider('badAnswers')]
    public function testAnAnswerOfFacebookThatCannotBeReadIsRefused(array $answers, string $cause): void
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
        yield 'a refused code' => [[self::answer(['error' => 'invalid_grant', 'access_token' => 'secret'], 400)], 'Facebook answered with the status 400'];
        yield 'another success' => [[self::answer(['access_token' => 'secret'], 201)], 'Facebook answered with the status 201'];
        yield 'a redirect' => [[new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: https://example.net/']])], 'Facebook could not be read'];
        yield 'not JSON' => [[new MockResponse('secret', ['response_headers' => ['content-type: application/json']])], 'Facebook gave an answer that is not JSON'];
        yield 'not an object' => [[new MockResponse('"secret"', ['response_headers' => ['content-type: application/json']])], 'Facebook gave an answer that is not an object'];
        yield 'no token' => [[self::answer(['token_type' => 'secret'])], 'the token endpoint gave no access token'];
        yield 'a list for a token' => [[self::answer(['access_token' => ['secret']])], 'the token endpoint gave no access token'];
        yield 'a token with a line break' => [[self::answer(['access_token' => "secret\r\nX: y"])], 'the token endpoint gave no access token'];
        yield 'a line break at the end' => [[self::answer(['access_token' => "secret\n"])], 'the token endpoint gave no access token'];
        yield 'a space first' => [[self::answer(['access_token' => ' secret'])], 'the token endpoint gave no access token'];
        yield 'a refused token' => [[self::answer(['access_token' => 'secret']), self::answer([], 401)], 'Facebook answered with the status 401'];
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
        $this->refused(['state' => $state, 'code' => 'c'], 'Facebook gave an answer that is not JSON');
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
        new SafeFacebookApi(new SafeHttpClient($http), '1234567890123456', 'a test secret', false)->reset();

        self::assertSame(1, $http->resets);
    }

    public function testTheAnswersAreBounded(): void
    {
        $limits = SafeFacebookApi::limits();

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

    private function provider(bool $logging = true, bool $requestProfile = false): FacebookProvider
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            /** @var array{headers: list<string>, body?: string, max_redirects?: mixed} $options */
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $options['headers'], 'body' => $options['body'] ?? '', 'redirects' => $options['max_redirects'] ?? null];
            $answer = array_shift($this->answers);

            return $answer instanceof Closure ? $answer() : ($answer ?? new MockResponse('', ['http_code' => 500]));
        });
        $settings = new FacebookSettings('1234567890123456', $requestProfile);
        $client = new SafeHttpClient($http, SafeFacebookApi::limits(), ['graph.facebook.com' => '93.184.215.14']);

        return new FacebookProvider(new FacebookSignIn(new SafeFacebookApi($client, '1234567890123456', 'a test secret', $requestProfile), $settings, new FacebookProfile($settings), new SignInAttempts(), $this->clock, $logging ? $this->logger : null));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function request(array $query = []): Request
    {
        $request = new Request($query);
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
