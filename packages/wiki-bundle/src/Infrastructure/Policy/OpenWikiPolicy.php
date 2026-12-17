<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Infrastructure\Policy;

use Override;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * The policy when the application names none: everyone reads, visitors included; every member creates and edits pages
 * that are not protected; the moderators listed also edit protected pages, move, delete and protect them.
 */
final readonly class OpenWikiPolicy implements WikiPolicyInterface
{
    /**
     * @param list<string> $moderators
     */
    public function __construct(
        private array $moderators = [],
    ) {
    }

    #[Override]
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
    {
        return match ($action) {
            WikiAction::Read => true,
            WikiAction::Create, WikiAction::Edit => null !== $member,
            WikiAction::EditProtected, WikiAction::Move, WikiAction::Delete, WikiAction::Protect, WikiAction::EraseRevision => \in_array($member, $this->moderators, true),
        };
    }
}
