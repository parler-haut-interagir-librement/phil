<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Http;

use Phil\UserBlocks\Context;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocksBundle\Infrastructure\Http\Exception\FilterRefused;
use Symfony\Component\HttpFoundation\Request;

/**
 * The keyword filter a member typed, or what is wrong with it in words of theirs: the exceptions of the library speak to
 * developers, in English.
 *
 * @internal
 */
final readonly class FilterForm
{
    public const int MAX_DAYS = 3650;

    private function __construct()
    {
    }

    /**
     * @throws FilterRefused
     */
    public static function read(Request $request): FilterDefinition
    {
        $title = $request->request->getString('title');
        $keywords = self::keywords($request->request->getString('keywords'));
        $contexts = self::contexts($request->request->all('contexts'));
        $days = trim($request->request->getString('days'));

        try {
            // A keyword and a context that are fine: what is refused here is the title.
            new FilterDefinition($title, [new Keyword('a')], [Context::Feed]);
        } catch (UserBlocksExceptionInterface) {
            throw new FilterRefused('error.title', ['%max%' => FilterDefinition::MAX_TITLE_LENGTH]);
        }

        if ([] === $contexts) {
            throw new FilterRefused('error.contexts');
        }

        if (1 !== preg_match('/^\d{0,4}$/D', $days) || (int) $days > self::MAX_DAYS) {
            throw new FilterRefused('error.days', ['%max%' => self::MAX_DAYS]);
        }

        return new FilterDefinition(
            $title,
            $keywords,
            $contexts,
            FilterAction::tryFrom($request->request->getString('filter_action')) ?? FilterAction::Warn,
            (int) $days > 0 ? (int) $days * 86_400 : null,
        );
    }

    /**
     * @return non-empty-list<Keyword>
     */
    private static function keywords(string $text): array
    {
        $lines = preg_split('/\R/u', $text);
        $words = array_values(array_filter(array_map(trim(...), false === $lines ? [] : $lines), static fn (string $word): bool => '' !== $word));

        if ([] === $words || \count($words) > FilterDefinition::MAX_KEYWORDS) {
            throw new FilterRefused('error.keywords', ['%max%' => FilterDefinition::MAX_KEYWORDS]);
        }

        $keywords = [];

        foreach ($words as $word) {
            try {
                $keyword = new Keyword($word);
            } catch (UserBlocksExceptionInterface) {
                throw new FilterRefused('error.keyword', ['%keyword%' => $word, '%max%' => Keyword::MAX_LENGTH]);
            }

            $key = mb_strtolower($keyword->text, 'UTF-8');

            if (isset($keywords[$key])) {
                throw new FilterRefused('error.keyword_twice', ['%keyword%' => $keyword->text]);
            }

            $keywords[$key] = $keyword;
        }

        return array_values($keywords);
    }

    /**
     * @param array<array-key, mixed> $names
     *
     * @return list<Context>
     */
    private static function contexts(array $names): array
    {
        $contexts = array_map(static fn (mixed $name): ?Context => \is_string($name) ? Context::tryFrom($name) : null, $names);

        return array_values(array_filter($contexts, static fn (?Context $context): bool => $context instanceof Context));
    }
}
