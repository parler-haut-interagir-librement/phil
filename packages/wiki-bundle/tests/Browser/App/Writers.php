<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Browser\App;

use Override;
use Phil\EditLockBundle\Application\EditPolicy;
use Phil\EditLockBundle\Application\HolderProvider;
use Phil\EditLockBundle\Domain\Model\Lease;
use Phil\EditLockBundle\Domain\ValueObject\Holder;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Who writes: the member of the cookie `writer`, allowed to edit everything and to take nothing over.
 */
final readonly class Writers implements HolderProvider, EditPolicy
{
    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function holder(): ?Holder
    {
        $writer = $this->requests->getCurrentRequest()?->cookies->getString('writer') ?? '';

        return '' === $writer ? null : self::named($writer);
    }

    public static function named(string $writer): Holder
    {
        return Holder::of($writer, ucfirst($writer));
    }

    #[Override]
    public function mayEdit(Holder $holder, string $resource): bool
    {
        return true;
    }

    #[Override]
    public function mayTakeOver(Holder $holder, Lease $lease): bool
    {
        return false;
    }
}
