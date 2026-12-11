<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Comments;

use Phil\Resource\ResourceReference;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\ValueObject\Author;

/**
 * The names of the `webmention:<id>` authors of the comments RepliesAsComments writes, for the application's
 * AuthorDirectory of phil/comments-bundle: the name the reply's h-card gives, or its address; null for another author.
 */
final readonly class MentionAuthors
{
    public function __construct(
        private MentionStore $store,
    ) {
    }

    public function name(ResourceReference $author): ?string
    {
        if (RepliesAsComments::AUTHOR_KIND !== $author->key) {
            return null;
        }

        $mention = $this->store->find($author->id);

        if (!$mention instanceof Mention) {
            return null;
        }

        if ($mention->author instanceof Author && '' !== $mention->author->name) {
            return $mention->author->name;
        }

        return ($mention->author->url ?? $mention->source)->display();
    }
}
