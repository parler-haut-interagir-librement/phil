<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * The open policy with "mod" as the moderator, plus pages hidden from everyone but "mod" by their slug, titles no one
 * creates by their slug, and members refused every action but reading.
 */
final class RulesPolicy implements WikiPolicyInterface
{
    /** @var list<string> */
    public array $hidden = [];

    /** @var list<string> */
    public array $readers = ['reader'];

    /** @var list<string> */
    public array $kept = [];

    /** Runs once, when an edit is asked for: what another process saves at that moment. */
    public ?Closure $meanwhile = null;

    #[Override]
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
    {
        if (WikiAction::Edit === $action && $this->meanwhile instanceof Closure) {
            $meanwhile = $this->meanwhile;
            $this->meanwhile = null;
            $meanwhile();
        }

        if ($page instanceof Page && \in_array($page->slug(), $this->hidden, true) && 'mod' !== $member) {
            return false;
        }

        if (WikiAction::Create === $action && $page instanceof Page && \in_array($page->slug(), $this->kept, true)) {
            return false;
        }

        if (\in_array($member, $this->readers, true)) {
            return WikiAction::Read === $action;
        }

        return match ($action) {
            WikiAction::Read => true,
            WikiAction::Create, WikiAction::Edit => null !== $member,
            default => 'mod' === $member,
        };
    }
}
