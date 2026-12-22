<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Infrastructure\Session;

use Override;
use Phil\OrganizationsBundle\Application\ActiveChoice;
use Phil\OrganizationsBundle\Application\Contract\ActiveChoiceStore;
use Phil\OrganizationsBundle\Domain\Exception\InvalidOrganization;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The active organization in the session, as plain text. Reading it never starts a session for a visitor who has none, so
 * their pages stay cacheable.
 */
final readonly class SessionActiveChoice implements ActiveChoiceStore
{
    public const string KEY = '_phil_organizations_active';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    #[Override]
    public function read(): ?ActiveChoice
    {
        $kept = $this->existing()?->get(self::KEY);

        if (!\is_array($kept) || !\is_string($kept['member'] ?? null) || !\is_string($kept['organization'] ?? null)) {
            return null;
        }

        $role = $kept['role'] ?? null;

        try {
            return new ActiveChoice(MemberId::fromString($kept['member']), OrganizationId::fromString($kept['organization']), \is_string($role) ? $role : null);
        } catch (InvalidOrganization) {
            return null;
        }
    }

    /**
     * @throws SessionNotFoundException when the request has no session, as behind a stateless firewall
     */
    #[Override]
    public function write(ActiveChoice $choice): void
    {
        $this->requests->getSession()->set(self::KEY, [
            'member' => $choice->memberId->value,
            'organization' => $choice->organizationId->value,
            'role' => $choice->role,
        ]);
    }

    #[Override]
    public function forget(): void
    {
        $this->existing()?->remove(self::KEY);
    }

    private function existing(): ?SessionInterface
    {
        $request = $this->requests->getMainRequest();

        if (!$request instanceof Request || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        return $session->isStarted() || $request->hasPreviousSession() ? $session : null;
    }
}
