<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Security;

use LogicException;
use Override;
use Phil\Ddd\Exception\InvalidValue;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use SensitiveParameter;
use SodiumException;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;
use Symfony\Component\Security\Http\RememberMe\ResponseListener;

/**
 * Binds the "remember me" cookie of a firewall to the tenant it was given on. Symfony binds it to the account and to
 * its user provider alone: copied to the host of another tenant, it would sign in there the account of the same
 * identifier.
 *
 * The handler of the firewall writes the cookie; `:<tenant>:<signature>` is added at the end of its value, where the
 * persistent handler still finds its series at the beginning. The signature covers the whole cookie, so that the end
 * of one cannot be moved to another. The tenant is checked before the inner handler loads any account, and a cookie
 * without a tenant is refused.
 *
 * A cookie renewed on a tenant that shares its accounts keeps the tenant it was first given on: otherwise it would
 * travel from one group of tenants to the next.
 *
 * @internal
 */
final readonly class TenantRememberMeHandler implements RememberMeHandlerInterface
{
    /**
     * Followed by the name of the firewall. The value is the reference of the tenant the accepted cookie was given on,
     * or false for a cookie given in no tenant.
     */
    public const string ORIGIN_ATTRIBUTE_PREFIX = '_phil_tenancy.remembered_on.';

    /**
     * Stands for no tenant: one character, which no reference encoded in base64 is.
     */
    private const string NO_TENANT = '-';

    /**
     * @param list<string> $secrets those of the firewall: the first one signs, all of them verify
     */
    public function __construct(
        private RememberMeHandlerInterface $inner,
        private TenantContext $context,
        private SignInReach $reach,
        private RequestStack $requests,
        private string $firewall,
        #[SensitiveParameter]
        private array $secrets,
    ) {
        if ([] === $secrets || \in_array('', $secrets, true)) {
            throw new LogicException(\sprintf('The "remember me" cookie of the firewall "%s" is signed for its tenant: its secret cannot be empty.', $firewall));
        }
    }

    #[Override]
    public function createRememberMeCookie(UserInterface $user): void
    {
        $before = $this->cookie();
        $this->inner->createRememberMeCookie($user);
        $this->bind($before, $this->context->current());
    }

    #[Override]
    public function consumeRememberMeCookie(RememberMeDetails $rememberMeDetails): UserInterface
    {
        [$value, $origin] = $this->verified($rememberMeDetails);

        if (!$this->reach->includesVisited($rememberMeDetails->getUserIdentifier(), $origin)) {
            throw new AuthenticationException('The cookie was given on another tenant.');
        }

        $before = $this->cookie();
        $user = $this->inner->consumeRememberMeCookie($rememberMeDetails->withValue($value));
        $this->bind($before, $origin);
        $this->requests->getMainRequest()?->attributes->set(self::ORIGIN_ATTRIBUTE_PREFIX.$this->firewall, $origin->value ?? false);

        return $user;
    }

    #[Override]
    public function clearRememberMeCookie(): void
    {
        $this->inner->clearRememberMeCookie();
    }

    /**
     * @return array{string, ?TenantId} the value the inner handler wrote, and the tenant of the cookie
     */
    private function verified(RememberMeDetails $details): array
    {
        $parts = explode(RememberMeDetails::COOKIE_DELIMITER, $details->getValue());
        $signature = array_pop($parts);
        $tenant = array_pop($parts) ?? '';
        $value = implode(RememberMeDetails::COOKIE_DELIMITER, $parts);

        foreach ($this->secrets as $secret) {
            if (hash_equals($this->signature($details->withValue($value), $tenant, $secret), $signature)) {
                return [$value, $this->tenant($tenant)];
            }
        }

        throw new AuthenticationException('The cookie names no tenant, or its signature is invalid.');
    }

    /**
     * Adds the tenant to the cookie the inner handler has just written, if it wrote one that signs in.
     */
    private function bind(?Cookie $before, ?TenantId $tenant): void
    {
        $cookie = $this->cookie();
        $value = $cookie?->getValue();

        if (!$cookie instanceof Cookie || $cookie === $before || null === $value) {
            return;
        }

        $details = RememberMeDetails::fromRawCookie($value);
        $reference = $tenant instanceof TenantId ? $this->encode($tenant->value) : self::NO_TENANT;
        $bound = $cookie->withValue($details->withValue(implode(RememberMeDetails::COOKIE_DELIMITER, [$details->getValue(), $reference, $this->signature($details, $reference, $this->secrets[0])]))->toString());

        // Symfony sends both the last cookie and the list: the unsigned one must leave neither.
        $attributes = $this->requests->getMainRequest()->attributes ?? new ParameterBag();
        $attributes->set(ResponseListener::COOKIE_ATTR_NAME, $bound);

        $cookies = $attributes->get(ResponseListener::COOKIES_ATTR_NAME);

        if (\is_array($cookies)) {
            $attributes->set(ResponseListener::COOKIES_ATTR_NAME, array_map(static fn (mixed $listed): mixed => $listed === $cookie ? $bound : $listed, $cookies));
        }
    }

    private function cookie(): ?Cookie
    {
        $cookie = $this->requests->getMainRequest()?->attributes->get(ResponseListener::COOKIE_ATTR_NAME);

        return $cookie instanceof Cookie ? $cookie : null;
    }

    /**
     * Each part is prefixed with its length, so that no two cookies are signed alike.
     */
    private function signature(RememberMeDetails $details, string $tenant, string $secret): string
    {
        $signed = '';

        foreach ([$details->getUserIdentifier(), (string) $details->getExpires(), $details->getValue(), $tenant] as $part) {
            $signed .= \strlen($part).':'.$part;
        }

        return $this->encode(hash_hmac('sha256', $signed, hash_hkdf('sha256', $secret, 32, 'phil_tenancy.remember_me'), true));
    }

    private function encode(string $value): string
    {
        return sodium_bin2base64($value, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function tenant(string $reference): ?TenantId
    {
        if (self::NO_TENANT === $reference) {
            return null;
        }

        try {
            return TenantId::fromString(sodium_base642bin($reference, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING));
        } catch (InvalidValue|SodiumException $exception) {
            throw new AuthenticationException('The tenant of the cookie is no longer a valid reference.', 0, $exception);
        }
    }
}
