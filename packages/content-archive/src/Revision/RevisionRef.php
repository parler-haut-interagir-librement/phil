<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\ItemRef;

/**
 * One revision of one content, for a review link or a comment to stay on the text its author had in front of them. Its
 * type and identifier are those of a `SharedResource` of `phil/share-links`: `content-revision` and `page:42@r7`.
 */
final readonly class RevisionRef
{
    public const string RESOURCE_TYPE = 'content-revision';

    private const int MAX_LENGTH = 255;

    public function __construct(
        public ItemRef $ref,
        public string $revisionId,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $revisionId)) {
            throw InvalidConfiguration::because('The identifier of a revision is 1 to 64 letters, digits, ".", "_" or "-".');
        }

        if (mb_strlen($this->resourceId(), 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidConfiguration::because(\sprintf('The identifiers of the content and of its revision hold %d characters at most together.', self::MAX_LENGTH));
        }
    }

    public function resourceId(): string
    {
        return $this->ref->key().'@'.$this->revisionId;
    }

    /**
     * Reads it back from the identifier of a resource: the last `@` starts the revision.
     */
    public static function fromResourceId(string $id): self
    {
        $position = strrpos($id, '@');

        if (false === $position) {
            throw InvalidConfiguration::because('The identifier of the resource names no revision.');
        }

        try {
            return new self(ItemRef::fromKey(substr($id, 0, $position)), substr($id, $position + 1));
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidConfiguration::because($invalidTransfer->getMessage());
        }
    }
}
