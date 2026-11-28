<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use Phil\PeerReview\Internal\Identifier;

/**
 * A reviewer who must not assess an author's work: teammates, relatives, a declared conflict.
 */
final readonly class Conflict
{
    public string $reviewer;

    public string $author;

    public function __construct(string $reviewer, string $author)
    {
        $this->reviewer = Identifier::check($reviewer, 'reviewer');
        $this->author = Identifier::check($author, 'author');
    }

    public function key(): string
    {
        return self::keyOf($this->reviewer, $this->author);
    }

    public static function keyOf(string $reviewer, string $author): string
    {
        return \strlen($reviewer).':'.$reviewer.'|'.$author;
    }
}
