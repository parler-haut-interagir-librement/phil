<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\Visibility;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The form of a list, read into a definition. The settings of the feed, whether the list is exclusive and which replies
 * it shows, are asked only when the pages have a feed: without one, the list keeps those it has.
 */
final class ListForm
{
    private function __construct()
    {
    }

    /**
     * @throws ChangeRefused           when the title or the description is refused
     * @throws BadRequestHttpException when a choice is none the form offers
     */
    public static function read(Request $request, bool $feed, ?ListDefinition $kept = null): ListDefinition
    {
        $title = self::title($request->request->getString('title'))->title;
        $visibility = Visibility::tryFrom($request->request->getString('visibility')) ?? throw new BadRequestHttpException('No such visibility.');
        $exclusive = $kept->exclusive ?? false;
        $replies = $kept->repliesPolicy ?? RepliesPolicy::List;

        if ($feed) {
            $exclusive = '1' === $request->request->getString('exclusive');
            $replies = RepliesPolicy::tryFrom($request->request->getString('replies_policy')) ?? throw new BadRequestHttpException('No such choice of replies.');
        }

        try {
            return new ListDefinition($title, $request->request->getString('description'), $visibility, $exclusive, $replies);
        } catch (InvalidUserList) {
            throw new ChangeRefused('error.description', ['%max%' => ListDefinition::MAX_DESCRIPTION_LENGTH], 'description');
        }
    }

    /**
     * A private list by its title alone.
     *
     * @throws ChangeRefused when the title is refused
     */
    public static function title(string $title, string $field = 'title'): ListDefinition
    {
        try {
            return new ListDefinition($title);
        } catch (InvalidUserList) {
            throw new ChangeRefused('error.title', ['%max%' => ListDefinition::MAX_TITLE_LENGTH], $field);
        }
    }

    /**
     * What the form shows again after a refusal, as it was sent.
     *
     * @return array{title: string, description: string, visibility: string, exclusive: bool, replies_policy: string}
     */
    public static function sent(Request $request): array
    {
        return [
            'title' => $request->request->getString('title'),
            'description' => $request->request->getString('description'),
            'visibility' => $request->request->getString('visibility'),
            'exclusive' => '1' === $request->request->getString('exclusive'),
            'replies_policy' => $request->request->getString('replies_policy'),
        ];
    }

    /**
     * What the form shows for a new list.
     *
     * @return array{title: string, description: string, visibility: string, exclusive: bool, replies_policy: string}
     */
    public static function blank(): array
    {
        return ['title' => '', 'description' => '', 'visibility' => Visibility::Private->value, 'exclusive' => false, 'replies_policy' => RepliesPolicy::List->value];
    }
}
