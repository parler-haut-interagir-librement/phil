<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Functional\SecondFactor;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\Oidc\ClientRegistry;
use Phil\IdentityProviderBundle\Application\SecondFactors;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Oidc\Pkce;
use Phil\IdentityProviderBundle\Domain\Totp\Totp;
use Phil\IdentityProviderBundle\Infrastructure\Security\SecondFactorListener;
use Phil\TermsBundle\Application\Terms;
use Phil\TermsBundle\Domain\AcceptanceChannel;
use Phil\TermsBundle\Infrastructure\Http\AcceptanceGate;
use Phil\TermsBundle\PhilTermsBundle;
use Phil\TermsBundle\Tests\Functional\SecondFactor\App\IdentityKernel;
use Phil\WebauthnFixtures\Device;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * A member who owes both a second factor and the terms, in an application with phil/identity-provider-bundle: the
 * second factor first, the terms next, and nothing else of the site before both.
 */
#[CoversClass(AcceptanceGate::class)]
#[CoversClass(PhilTermsBundle::class)]
final class SecondFactorTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple violet';

    private KernelBrowser $client;

    private Account $account;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new IdentityKernel('test', true);
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $entityManager = $this->service(EntityManagerInterface::class, 'doctrine.orm.entity_manager');
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropDatabase();
        $tool->createSchema($metadata);

        $accounts = $this->service(Accounts::class);
        $account = $accounts->register('ada@example.com', self::PASSWORD, 'Ada');
        self::assertNotNull($account);
        $accounts->verifyEmail($account);
        $this->account = $account;
        $this->service(Terms::class)->publish('terms', ['en' => 'Be kind.']);
    }

    public function testTheSecondFactorThenTheTermsLeadToThePageAskedFor(): void
    {
        $code = $this->enrolled();
        $this->signIn();

        $this->client->request('GET', '/terms/accept');
        self::assertResponseRedirects('/two-factor', message: 'The terms are accepted by a proven member only.');
        $this->client->request('GET', '/home?tab=2');
        self::assertResponseRedirects('/two-factor');
        $this->answerTheChallenge($code);
        self::assertResponseRedirects('/home?tab=2');

        $this->client->followRedirect();
        self::assertResponseRedirects('/terms/accept?target=/home?tab%3D2', 303);
        $this->acceptTheTerms();
        self::assertResponseRedirects('/home?tab=2', 303);
        $this->client->followRedirect();
        self::assertSame('a page of the site', $this->client->getResponse()->getContent());
    }

    public function testAPasskeyAnswersTheChallengeWhileTheTermsAreOwed(): void
    {
        $passkey = $this->passkey();
        $this->enrolled();
        $this->signIn();
        $this->client->request('GET', '/home');
        self::assertResponseRedirects('/two-factor');

        $this->client->request('POST', '/passkey/login', server: ['CONTENT_TYPE' => 'application/json'], content: $passkey->sign($this->challengeOf('/passkey/options'), $this->account->id()));

        self::assertResponseIsSuccessful();
        self::assertSame(['redirect' => '/home'], $this->json());
        $this->client->request('GET', '/home');
        self::assertResponseRedirects('/terms/accept?target=/home', 303);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function waysOut(): iterable
    {
        yield 'the logout of the firewall' => ['/logout'];
        yield 'the logout a client of OpenID Connect asks for' => ['/oidc/logout'];
    }

    #[DataProvider('waysOut')]
    public function testAMemberWhoRefusesTheTermsSignsOut(string $path): void
    {
        $code = $this->enrolled();
        $this->signIn();
        $this->client->request('GET', '/home');
        $this->answerTheChallenge($code);

        $this->signOutAt($path);
    }

    public function testTheGateLetsThroughEveryRouteTheSecondFactorLeavesOpen(): void
    {
        self::assertSame([], array_diff(SecondFactorListener::OPEN_ROUTES, AcceptanceGate::SIGN_IN_ROUTES));
    }

    public function testAClientOfOpenIdConnectGetsItsAnswerAfterBothSteps(): void
    {
        $code = $this->enrolled();
        $this->service(ClientRegistry::class)->register('app', 'The App', ['https://app.example/cb'], [], ['email']);
        $authorize = '/oidc/authorize?'.http_build_query(['response_type' => 'code', 'client_id' => 'app', 'redirect_uri' => 'https://app.example/cb', 'scope' => 'openid email', 'state' => 'xyz', 'code_challenge' => Pkce::challengeOf(str_repeat('v', 43)), 'code_challenge_method' => 'S256']);

        $this->client->request('GET', $authorize);
        self::assertResponseRedirects('http://localhost/login');
        $this->signIn();
        $this->client->followRedirect();
        self::assertResponseRedirects('/two-factor');
        $this->answerTheChallenge($code);
        $this->client->followRedirect();
        self::assertStringStartsWith('/terms/accept?target=/oidc/authorize?', (string) $this->client->getResponse()->headers->get('Location'));
        $this->acceptTheTerms();
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'The App asks for access');
    }

    public function testTheTermsLeadBackToTheEnrolmentOfASecondFactor(): void
    {
        $this->signIn();
        $this->client->request('GET', '/account/two-factor');
        self::assertResponseRedirects('/terms/accept?target=/account/two-factor', 303);
        $this->acceptTheTerms();
        self::assertResponseRedirects('/account/two-factor', 303);
        $this->client->followRedirect();
        self::assertCount(1, $this->client->getCrawler()->filter('a[href^="otpauth"]'));
    }

    private function signIn(): void
    {
        $this->client->request('POST', '/login', ['_username' => 'ada@example.com', '_password' => self::PASSWORD]);
        self::assertResponseRedirects();
    }

    /**
     * Gives the account an authenticator application, and returns a recovery code.
     */
    private function enrolled(): string
    {
        $factors = $this->service(SecondFactors::class);
        $secret = $factors->enroll($this->account)['secret'];

        return $factors->confirm($this->account, Totp::fromBase32($secret)->at(time()))[0] ?? '';
    }

    private function answerTheChallenge(string $code): void
    {
        $crawler = $this->client->request('GET', '/two-factor');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form')->eq(1)->form(['code' => $code]));
    }

    private function acceptTheTerms(): void
    {
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form')->form(['accept[terms]' => '1']));
    }

    private function signOutAt(string $path): void
    {
        $crawler = $this->client->request('GET', $path);

        if ('/logout' !== $path) {
            self::assertResponseIsSuccessful();
            $this->client->submit($crawler->filter('form')->form());
            self::assertResponseIsSuccessful();
        }

        $this->client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');
    }

    /**
     * Registers a passkey while no terms are owed yet, then signs out.
     */
    private function passkey(): Device
    {
        $this->signIn();
        $this->service(Terms::class)->accept($this->account->id(), 'terms', 1, AcceptanceChannel::Api);
        $crawler = $this->client->request('GET', '/account/passkeys');
        $token = (string) $crawler->filter('[data-phil--identity-provider-bundle--passkey-token-value]')->attr('data-phil--identity-provider-bundle--passkey-token-value');
        $device = new Device('localhost', 'http://localhost');
        $this->client->request('POST', '/account/passkeys/register?name=Laptop', server: ['HTTP_X_CSRF_TOKEN' => $token, 'CONTENT_TYPE' => 'application/json'], content: $device->register($this->challengeOf('/account/passkeys/options', $token)));
        self::assertResponseStatusCodeSame(201);
        $this->client->request('GET', '/logout');
        $this->service(Terms::class)->publish('terms', ['en' => 'Be kinder.']);

        return $device;
    }

    private function challengeOf(string $path, string $token = ''): string
    {
        $this->client->request('POST', $path, server: ['HTTP_X_CSRF_TOKEN' => $token]);
        self::assertResponseIsSuccessful();
        $challenge = $this->json()['challenge'] ?? null;
        self::assertIsString($challenge);

        return $challenge;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(): array
    {
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($json);

        return $json;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
