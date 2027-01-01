<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Functional\App;

use Override;
use Phil\EquipmentRentalBundle\Application\Contract\Renters;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Grants the roles named in the header `X-Roles`, and signs in the renter named in `X-Renter`.
 */
final readonly class HeaderAccess implements AuthorizationCheckerInterface, Renters
{
    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
    {
        return \in_array($attribute, explode(',', $this->requests->getCurrentRequest()?->headers->get('X-Roles') ?? ''), true);
    }

    #[Override]
    public function current(): ?string
    {
        return $this->requests->getCurrentRequest()?->headers->get('X-Renter');
    }

    #[Override]
    public function label(string $holder): ?string
    {
        return 'card-1' === $holder ? 'Ada' : null;
    }
}
