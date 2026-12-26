<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Twig;

use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Twig\Attribute\AsTwigFunction;

/**
 * The lists a member shared, for their profile:
 *
 * ```twig
 * {% for list in user_lists_shared(profile.id) %}
 *     <a href="{{ path('phil_user_lists_show', {list: list.id}) }}">{{ list.definition.title }}</a>
 * {% endfor %}
 * ```
 */
final readonly class UserListsExtension
{
    public function __construct(
        private UserLists $lists,
    ) {
    }

    /**
     * @return list<UserList>
     */
    #[AsTwigFunction('user_lists_shared')]
    public function shared(string $member): array
    {
        return $this->lists->sharedListsOf($member);
    }
}
