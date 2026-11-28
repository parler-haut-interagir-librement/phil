<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Fixtures;

use Phil\ContentAccessBundle\Infrastructure\Security\AccessSubject;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A user signed in by email address, known to content access by a stable identifier.
 */
final readonly class SubjectUser implements UserInterface, AccessSubject
{
    public function __construct(private string $email, private string $id, private ?string $domain)
    {
    }

    public function accessId(): string
    {
        return $this->id;
    }

    public function verifiedEmailDomain(): ?string
    {
        return $this->domain;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }
}
