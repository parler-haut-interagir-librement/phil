<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The form of a list, read into a definition. The access "open" is offered only when a contribution policy lets someone
 * use it; a list that has it already keeps it.
 */
final class ListForm
{
    private function __construct()
    {
    }

    /**
     * @throws ChangeRefused           when the title or the description is refused
     * @throws BadRequestHttpException when the access is none the form offers
     */
    public static function read(Request $request, bool $open, ?ListDefinition $kept = null): ListDefinition
    {
        $title = self::title($request->request->getString('title'))->title;
        $access = Access::tryFrom($request->request->getString('access'));

        if (!$access instanceof Access || (Access::Open === $access && !$open && Access::Open !== $kept?->access)) {
            throw new BadRequestHttpException('No such access.');
        }

        try {
            return new ListDefinition($title, $request->request->getString('description'), $access, '1' === $request->request->getString('ranked'));
        } catch (InvalidCuratedList) {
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
        } catch (InvalidCuratedList) {
            throw new ChangeRefused('error.title', ['%max%' => ListDefinition::MAX_TITLE_LENGTH], $field);
        }
    }

    /**
     * What the form shows again after a refusal, as it was sent.
     *
     * @return array{title: string, description: string, access: string, ranked: bool}
     */
    public static function sent(Request $request): array
    {
        return [
            'title' => $request->request->getString('title'),
            'description' => $request->request->getString('description'),
            'access' => $request->request->getString('access'),
            'ranked' => '1' === $request->request->getString('ranked'),
        ];
    }

    /**
     * What the form shows for a new list.
     *
     * @return array{title: string, description: string, access: string, ranked: bool}
     */
    public static function blank(): array
    {
        return ['title' => '', 'description' => '', 'access' => Access::Private->value, 'ranked' => false];
    }
}
