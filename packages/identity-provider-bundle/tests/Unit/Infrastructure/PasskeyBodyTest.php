<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Application\Passkeys;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RelyingParty;
use Phil\IdentityProviderBundle\Infrastructure\Http\Pages;
use Phil\IdentityProviderBundle\Infrastructure\Http\PasskeyController;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryPasskeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\ArrayChallengeStore;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Authenticator;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\AuthenticationMethodBadge;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The answer of a passkey is read to one byte past `Passkeys::MAX_RESPONSE` and no further, with or without a
 * `Content-Length`, and refused unread when its `Content-Length` declares more, signed out at sign-in as signed in at
 * registration.
 */
#[CoversClass(PasskeyAuthenticator::class)]
#[CoversClass(PasskeyController::class)]
final class PasskeyBodyTest extends TestCase
{
    private Services $services;

    private Passkeys $passkeys;

    protected function setUp(): void
    {
        $this->services = new Services();
        $this->passkeys = new Passkeys(new RelyingParty('example.com', 'Example', ['https://example.com']), new InMemoryPasskeyRepository(), $this->services->accounts, new ArrayChallengeStore(), $this->services->journal, $this->services->clock);
    }

    public function testASignInLongerThanAnAnswerIsRefusedOneBytePastTheLimit(): void
    {
        $this->passkeys->signInOptions();
        [$request, $stream] = $this->request(Passkeys::MAX_RESPONSE + 4096);

        try {
            new PasskeyAuthenticator($this->passkeys, new TokenStorage())->authenticate($request);
            self::fail('A body past the limit signs nobody in.');
        } catch (CustomUserMessageAuthenticationException $customUserMessageAuthenticationException) {
            self::assertSame('passkey.refused', $customUserMessageAuthenticationException->getMessageKey());
            self::assertSame(0, $customUserMessageAuthenticationException->getCode());
        }

        self::assertSame(Passkeys::MAX_RESPONSE + 1, ftell($stream));
    }

    public function testARegistrationLongerThanAnAnswerIsRefusedOneBytePastTheLimit(): void
    {
        $account = $this->services->account();
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new AccountUser($account), 'main'));

        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $pages = new Pages(new Environment(new ArrayLoader()), $tokens, $authorization, $csrf, self::createStub(UrlGeneratorInterface::class), 'layout', 'step_up');
        $this->passkeys->registrationOptions($account);
        [$request, $stream] = $this->request(Passkeys::MAX_RESPONSE + 4096);
        $request->headers->set('X-CSRF-Token', 'token');

        $response = new PasskeyController($pages, $this->passkeys)->register($request);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('{"error":"passkey.refused"}', $response->getContent());
        self::assertSame(Passkeys::MAX_RESPONSE + 1, ftell($stream));
    }

    public function testASyncedPasskeyIsASoftwareKeyAndAVerifiedOneAlsoASecondFactor(): void
    {
        foreach ([[0x05, ['hwk', 'user', 'mfa']], [0x1D, ['swk', 'user', 'mfa']], [0x19, ['swk', 'user']]] as [$flags, $methods]) {
            $authenticator = new Authenticator(flags: $flags);
            $account = $this->services->account(email: \sprintf('%d@example.com', $flags));
            $options = $this->passkeys->registrationOptions($account);
            \assert(\is_string($options['challenge']));
            $this->passkeys->register($account, $authenticator->register($options['challenge']), 'Key');
            $options = $this->passkeys->signInOptions();
            \assert(\is_string($options['challenge']));

            $passport = new PasskeyAuthenticator($this->passkeys, new TokenStorage())->authenticate(Request::create('/passkey/login', 'POST', content: $authenticator->sign($options['challenge'])));

            self::assertSame($methods, $passport->getBadge(AuthenticationMethodBadge::class)?->methods);
        }
    }

    public function testAShortAnswerThatIsNoCredentialIsRefusedByPasskeysAtSignInAndAtRegistration(): void
    {
        $this->passkeys->signInOptions();
        $request = Request::create('/passkey/login', 'POST', content: 'not a credential');

        try {
            new PasskeyAuthenticator($this->passkeys, new TokenStorage())->authenticate($request);
            self::fail('An answer that is no credential signs nobody in.');
        } catch (CustomUserMessageAuthenticationException $customUserMessageAuthenticationException) {
            self::assertSame('passkey.refused', $customUserMessageAuthenticationException->getMessageKey());
        }

        $account = $this->services->account();
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new AccountUser($account), 'main'));

        $authorization = self::createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);
        $csrf = self::createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $pages = new Pages(new Environment(new ArrayLoader()), $tokens, $authorization, $csrf, self::createStub(UrlGeneratorInterface::class), 'layout', 'step_up');
        $this->passkeys->registrationOptions($account);
        $registration = Request::create('/passkey/register', 'POST', content: 'not a credential');
        $registration->headers->set('X-CSRF-Token', 'token');

        $response = new PasskeyController($pages, $this->passkeys)->register($registration);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('{"error":"passkey.refused"}', $response->getContent());
    }

    public function testASignInDeclaredLongerThanAnAnswerIsRefusedUnread(): void
    {
        $this->passkeys->signInOptions();
        [$request, $stream] = $this->request(16);
        $request->headers->set('Content-Length', (string) (Passkeys::MAX_RESPONSE + 1));

        try {
            new PasskeyAuthenticator($this->passkeys, new TokenStorage())->authenticate($request);
            self::fail('A length declared past the limit signs nobody in.');
        } catch (CustomUserMessageAuthenticationException $customUserMessageAuthenticationException) {
            self::assertSame('passkey.refused', $customUserMessageAuthenticationException->getMessageKey());
            self::assertSame(0, $customUserMessageAuthenticationException->getCode());
        }

        self::assertSame(0, ftell($stream));
    }

    /**
     * @return array{Request, resource}
     */
    private function request(int $bytes): array
    {
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat(' ', $bytes));
        rewind($stream);
        $request = Request::create('/passkey/login', 'POST', content: $stream);
        $request->headers->remove('Content-Length');

        return [$request, $stream];
    }
}
