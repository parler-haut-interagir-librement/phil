<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

/**
 * The `Link` header of an answer, read for the targets of `rel="webmention"` (RFC 8288): each link is `<target>`
 * followed by parameters, links are separated by commas, and `rel` holds one or more relations separated by spaces,
 * quoted or not, compared without case. A malformed link is skipped; a target is given as written, to be resolved
 * against the address that answered.
 */
final readonly class LinkHeader
{
    private function __construct()
    {
    }

    /**
     * @return list<string> the targets in the order they are written
     */
    public static function webmentionTargets(string $header): array
    {
        $targets = [];
        preg_match_all('/<([^<>]*+)>((?:[ \t]*+;[ \t]*+(?:[^;,"]++|"[^"]*+")*+)*+)/', $header, $links, \PREG_SET_ORDER);

        foreach ($links as $link) {
            if (1 !== preg_match('/;[ \t]*+rel[ \t]*+=[ \t]*+(?:"([^"]*+)"|([^;, \t"]++))/i', $link[2], $rel)) {
                continue;
            }

            $relations = preg_split('/[ \t]++/', strtolower('' !== $rel[1] ? $rel[1] : ($rel[2] ?? '')), -1, \PREG_SPLIT_NO_EMPTY);

            if (\is_array($relations) && \in_array('webmention', $relations, true)) {
                $targets[] = $link[1];
            }
        }

        return $targets;
    }
}
