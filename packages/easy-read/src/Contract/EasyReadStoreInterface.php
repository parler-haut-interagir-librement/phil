<?php

declare(strict_types=1);

namespace Phil\EasyRead\Contract;

use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Level;
use Phil\EasyRead\Version;

/**
 * Where the versions are kept, closed ones too. The library checks every identifier and every bound before it calls the
 * store.
 */
interface EasyReadStoreInterface
{
    public function find(string $version): ?Version;

    /**
     * Records a version; one with the same identifier is replaced.
     */
    public function save(Version $version): void;

    /**
     * The versions of the content item, every level, locale and status, in the order they were created.
     *
     * @return list<Version>
     */
    public function versionsOf(ContentRef $content, int $limit, int $offset): array;

    /**
     * The validated version of the content item at that level in that locale, if there is one: there is one at most.
     */
    public function findValidated(ContentRef $content, Level $level, string $locale): ?Version;

    /**
     * The versions the member wrote, reviewed in their current round or withdrew, in the order they were created.
     *
     * @return list<Version>
     */
    public function versionsInvolving(string $member): array;

    /**
     * Removes every version of the content item.
     */
    public function forgetContent(ContentRef $content): void;

    /**
     * Takes the member's name off every version, as Version::withoutMember() does; the versions stay.
     */
    public function forgetMember(string $member): void;
}
