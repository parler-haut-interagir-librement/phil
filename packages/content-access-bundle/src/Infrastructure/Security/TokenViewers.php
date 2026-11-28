<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Infrastructure\Security;

use Override;
use Phil\ContentAccess\Exception\InvalidViewer;
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The viewer from Symfony Security: the user of the token, by the identifier Symfony knows them by — or by
 * `AccessSubject::accessId()` when the user class implements it —, the roles the token reaches through the role
 * hierarchy, the verified email domain an `AccessSubject` gives, and the client address of the main request, which
 * honours the trusted proxies of the application. A token without a user is an anonymous visitor.
 *
 * Roles that are not identifiers in the sense of `phil/content-access` are left out, and only the first hundred are
 * kept: a rule can only name an identifier.
 */
final readonly class TokenViewers implements ViewerProvider
{
    public function __construct(
        private ?TokenStorageInterface $tokens = null,
        private ?RequestStack $requests = null,
        private ?RoleHierarchyInterface $roles = null,
    ) {
    }

    #[Override]
    public function current(): Viewer
    {
        return $this->of($this->tokens?->getToken());
    }

    /**
     * The viewer a token stands for, such as the token a voter is asked about.
     *
     * @throws InvalidViewer when the user's identifier or verified email domain is refused
     */
    public function of(?TokenInterface $token): Viewer
    {
        $ip = $this->requests?->getMainRequest()?->getClientIp();
        $user = $token?->getUser();

        if (!$token instanceof TokenInterface || !$user instanceof UserInterface) {
            return Viewer::anonymous($ip);
        }

        $id = $user instanceof AccessSubject ? $user->accessId() : $token->getUserIdentifier();
        $domain = $user instanceof AccessSubject ? $user->verifiedEmailDomain() : null;

        return Viewer::member($id, $this->rolesOf($token), $domain, $ip);
    }

    /**
     * @return list<string>
     */
    private function rolesOf(TokenInterface $token): array
    {
        $names = $token->getRoleNames();
        $reachable = $this->roles?->getReachableRoleNames($names) ?? $names;
        $roles = array_values(array_filter(array_unique($reachable), static fn (string $role): bool => 1 === preg_match(Viewer::ROLE_PATTERN, $role)));

        return \array_slice($roles, 0, Viewer::MAX_ROLES);
    }
}
