<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Contract;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * What the library reads of the contents themselves.
 */
interface ContentInspector
{
    /**
     * `null` when the content does not exist any more, in any language.
     */
    public function inspect(Publication $publication): ?ContentFacts;

    /**
     * The languages a content is written in, online or not; none when it does not exist any more.
     *
     * @return list<Publication>
     */
    public function languagesOf(ContentReference $reference): array;

    /**
     * Every content of a kind, in each language it is online in.
     *
     * @return iterable<Publication>
     */
    public function online(string $kind): iterable;
}
