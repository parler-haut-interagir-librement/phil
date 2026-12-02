<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use Phil\Url\Url;
use Phil\UserBlocks\Exception\InvalidUserBlock;

/**
 * A piece of content as the restrictions read it: its author, its text, the groups where it is posted and the domains
 * it names — the hosts of its links, the server its author comes from.
 *
 * The text is at most 1 MiB; bytes that are not UTF-8 are replaced before a keyword is looked for. A piece of content
 * is posted in 32 groups at most and names 64 domains at most, each read once.
 */
final readonly class Content
{
    public const int MAX_TEXT_BYTES = 1_048_576;

    public const int MAX_GROUPS = 32;

    public const int MAX_DOMAINS = 64;

    public string $author;

    public string $text;

    /** @var list<string> */
    public array $groups;

    /** @var list<string> */
    public array $domains;

    /**
     * @param list<string>     $groups
     * @param list<string|Url> $domains hosts, or addresses read by `phil/url` whose hosts are taken
     */
    public function __construct(string $author, string $text = '', array $groups = [], array $domains = [])
    {
        if (\strlen($text) > self::MAX_TEXT_BYTES) {
            throw InvalidUserBlock::because(\sprintf('The text of a piece of content is at most %d bytes.', self::MAX_TEXT_BYTES));
        }

        if (\count($groups) > self::MAX_GROUPS || \count($domains) > self::MAX_DOMAINS) {
            throw InvalidUserBlock::because(\sprintf('A piece of content is posted in %d groups and names %d domains at most.', self::MAX_GROUPS, self::MAX_DOMAINS));
        }

        $this->author = Identifier::member($author);
        $this->text = mb_check_encoding($text, 'UTF-8') ? $text : mb_scrub($text, 'UTF-8');
        $this->groups = array_values(array_unique(array_map(Identifier::group(...), $groups)));
        $this->domains = array_values(array_unique(array_map(
            static fn (string|Url $domain): string => Identifier::domain($domain instanceof Url ? $domain->host : $domain),
            $domains,
        )));
    }
}
