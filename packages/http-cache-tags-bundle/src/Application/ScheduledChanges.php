<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Application;

use DateTimeImmutable;

/**
 * The entities whose publication or withdrawal was scheduled: no flush marks the moment they appear or leave, so
 * `phil:http-cache-tags:purge-scheduled` asks for them and purges their tags, as their resolvers name them. The
 * application writes one per kind of scheduled entity; the bundle finds them by autoconfiguration.
 */
interface ScheduledChanges
{
    /**
     * @return iterable<object> the entities published or withdrawn after `$since`, up to `$until` included
     */
    public function changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable;
}
