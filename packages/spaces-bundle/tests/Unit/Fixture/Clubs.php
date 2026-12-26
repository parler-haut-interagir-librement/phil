<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Fixture;

use Override;
use Phil\SpacesBundle\Application\Contract\SpaceKindInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The groups of the tests: `chess`, organized by ada, whose member is bob, open to visitors, and `go`, organized by cleo.
 */
final class Clubs implements SpaceKindInterface
{
    public const string HOSTILE = 'Chess <script>alert("x")</script>';

    private const array ROLES = [
        'chess' => ['ada' => ['organizer'], 'bob' => ['member'], '' => ['visitor']],
        'go' => ['cleo' => ['organizer']],
    ];

    /** @var array<string, string|null> the address of the page by space, none by default */
    public array $urls = ['chess' => '/clubs/chess'];

    /**
     * @param array<string, string> $roles
     */
    public function __construct(
        private readonly string $name = 'group',
        private readonly array $roles = ['organizer' => 'Organizer', 'member' => 'club.member', 'visitor' => 'Visitor <b>'],
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function label(string $id): ?string
    {
        return ['chess' => self::HOSTILE, 'go' => 'Go'][$id] ?? null;
    }

    #[Override]
    public function url(string $id): ?string
    {
        return $this->urls[$id] ?? null;
    }

    #[Override]
    public function roles(): array
    {
        return $this->roles;
    }

    #[Override]
    public function managerRoles(): array
    {
        return ['organizer'];
    }

    #[Override]
    public function rolesOf(?UserInterface $user, string $id): array
    {
        return self::ROLES[$id][$user?->getUserIdentifier() ?? ''] ?? [];
    }
}
