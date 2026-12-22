<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Robots;

use Phil\Url\Url;

/**
 * The rules of one robots.txt for one crawler, read as RFC 9309 reads them: the groups that name the crawler's product
 * token, merged, or else the groups of `*`; the longest pattern that matches the path and query wins, `Allow` when an
 * `Allow` and a `Disallow` are as long. `*` matches any characters and a final `$` the end of the address.
 *
 * Only the first `MAX_BYTES` are read, the least RFC 9309 asks a crawler to read; `/robots.txt` itself is never
 * excluded.
 */
final readonly class RobotsRules
{
    public const int MAX_BYTES = 500 * 1024;

    /**
     * @param list<array{allow: bool, pattern: string}> $rules
     */
    private function __construct(
        private array $rules,
    ) {
    }

    /**
     * @param string $agent the crawler's product token, `PhilLinkChecker`
     */
    public static function parse(string $robotsTxt, string $agent): self
    {
        $agent = strtolower($agent);
        /** @var list<list<string>> $agents the agents of each group */
        $agents = [];
        /** @var list<list<array{allow: bool, pattern: string}>> $rules the rules of each group */
        $rules = [];
        $readingAgents = false;

        foreach (explode("\n", strtr(substr($robotsTxt, 0, self::MAX_BYTES), ["\r\n" => "\n", "\r" => "\n"])) as $line) {
            $line = explode('#', $line, 2)[0];
            $colon = strpos($line, ':');

            if (false === $colon) {
                continue;
            }

            $field = strtolower(trim(substr($line, 0, $colon)));
            $value = trim(substr($line, $colon + 1));
            $group = \count($agents) - 1;

            if ('user-agent' === $field) {
                if (!$readingAgents) {
                    $agents[] = [];
                    $rules[] = [];
                    $readingAgents = true;
                    ++$group;
                }

                $agents[$group][] = strtolower($value);
            } elseif ('allow' === $field || 'disallow' === $field) {
                $readingAgents = false;

                // A rule before any user-agent belongs to no group; an empty `Disallow` allows everything.
                if ($group >= 0 && '' !== $value) {
                    $rules[$group][] = ['allow' => 'allow' === $field, 'pattern' => $value];
                }
            }
        }

        $named = array_keys(array_filter($agents, static fn (array $names): bool => \in_array($agent, $names, true)));

        if ([] === $named) {
            $named = array_keys(array_filter($agents, static fn (array $names): bool => \in_array('*', $names, true)));
        }

        return new self(array_merge(...array_map(static fn (int $group): array => $rules[$group], $named)));
    }

    /**
     * The `Disallow` rule that excludes the address, as written; null when the address may be crawled.
     */
    public function exclusion(Url $url): ?string
    {
        $path = $url->path.(null === $url->query ? '' : '?'.$url->query);

        if ('/robots.txt' === $path) {
            return null;
        }

        $winner = null;

        foreach ($this->rules as $rule) {
            if (!$this->matches($rule['pattern'], $path)) {
                continue;
            }

            $longer = null === $winner || \strlen($rule['pattern']) > \strlen($winner['pattern']);

            if ($longer || $rule['allow'] && \strlen($rule['pattern']) === \strlen($winner['pattern'])) {
                $winner = $rule;
            }
        }

        return null === $winner || $winner['allow'] ? null : 'Disallow: '.$winner['pattern'];
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $regex = str_replace('\*', '.*', preg_quote($anchored ? substr($pattern, 0, -1) : $pattern, '~'));

        return 1 === preg_match('~^'.$regex.($anchored ? '$~D' : '~'), $path);
    }
}
