<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use InvalidArgumentException;

/**
 * A contribution as a history shows it: its title and, when it has one, its page.
 */
final readonly class SubjectView
{
    /**
     * @param string|null $url An absolute path of the site or an http(s) address
     */
    public function __construct(
        public string $title,
        public ?string $url = null,
    ) {
        if ('' === trim($title)) {
            throw new InvalidArgumentException('A subject is shown under a title.');
        }

        if (null !== $url && 1 !== preg_match('#^(?:https?://[^/\\\\\s]|/(?![/\\\\]))[^\\\\\s\p{Cc}]*$#Dui', $url)) {
            throw new InvalidArgumentException('The page of a subject is an absolute path of the site or an http(s) address.');
        }
    }
}
