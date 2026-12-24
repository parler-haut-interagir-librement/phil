<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Functional\App;

use DateTimeImmutable;
use Override;
use Phil\SamlSp\Attribute\SamlIdentity;
use Phil\SamlSp\Exception\SamlException;
use Phil\SamlSpBundle\Application\Contract\SamlAccounts;
use Phil\SamlSpBundle\Infrastructure\Security\SamlAttributes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Signs in as the authenticator of `phil/saml-sp-bundle` does once it accepted a response, without the XML: the query
 * states the instant and the context of the authentication.
 */
final class SamlDoor extends AbstractAuthenticator
{
    public const string PATH = '/saml-door';

    public function __construct(private readonly SamlAccounts $accounts)
    {
    }

    #[Override]
    public function supports(Request $request): bool
    {
        return self::PATH === $request->getPathInfo();
    }

    #[Override]
    public function authenticate(Request $request): SelfValidatingPassport
    {
        $context = $request->query->getString('context');
        $identity = new SamlIdentity('https://sts.example.test/', 'n-1', null, null, new DateTimeImmutable('@'.$request->query->getInt('at')), null, '' === $context ? null : $context, '_a', [], []);

        try {
            $user = $this->accounts->create('acme', $identity);
        } catch (SamlException $samlException) {
            throw new CustomUserMessageAuthenticationException('Refused.', [], 0, $samlException);
        }

        $passport = new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn (): UserInterface => $user));
        $passport->setAttribute(SamlAttributes::IDENTITY, $identity);

        return $passport;
    }

    #[Override]
    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $token = parent::createToken($passport, $firewallName);
        $token->setAttribute(SamlAttributes::IDENTITY_PROVIDER, 'acme');

        return $token;
    }

    #[Override]
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new Response('in');
    }

    #[Override]
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new Response('refused', Response::HTTP_FORBIDDEN);
    }
}
