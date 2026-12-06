<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * What the services of the package share: the store, the policy, and the lookups and checks every one of them makes.
 * It holds no state between calls.
 */
final readonly class WikiAccess
{
    public function __construct(
        public WikiRepositoryInterface $repository,
        public WikiPolicyInterface $policy,
    ) {
    }

    /**
     * @throws PageNotFound
     */
    public function page(string $pageId): Page
    {
        return $this->repository->find(Identifier::id($pageId, 'page')) ?? throw PageNotFound::of($pageId);
    }

    /**
     * @throws ActionNotAllowed when the policy refuses
     */
    public function allow(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): void
    {
        if (null === $member && WikiAction::Read !== $action || !$this->policy->allows($action, $member, $wiki, $page)) {
            throw ActionNotAllowed::because(\sprintf('The policy refuses "%s" on the wiki "%s".', $action->value, $wiki));
        }
    }

    /**
     * Refuses an edit of a page as the policy does: a protected page asks for the right to edit protected pages.
     *
     * @throws ActionNotAllowed
     */
    public function allowEdit(string $member, Page $page): void
    {
        $this->allow($page->isProtected() ? WikiAction::EditProtected : WikiAction::Edit, $member, $page->wiki(), $page);
    }

    public function readable(?string $member, Page $page): bool
    {
        return $this->policy->allows(WikiAction::Read, $member, $page->wiki(), $page);
    }
}
