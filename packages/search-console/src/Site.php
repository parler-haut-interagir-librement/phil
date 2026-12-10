<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use Phil\SearchConsole\Exception\InvalidQuery;

/**
 * A property the account that reads has in Search Console, with what it may do on it.
 */
final readonly class Site
{
    public function __construct(
        public Property $property,
        public PermissionLevel $permissionLevel,
    ) {
    }

    /**
     * The site of an entry of `sites.list`, or null when its address is none phil/url reads — a property of an IP
     * address, say — and the package could not query it. A level the package does not know counts as unverified.
     */
    public static function read(Answer $entry): ?self
    {
        $siteUrl = $entry->string('siteUrl');

        try {
            $property = Property::of($siteUrl);
        } catch (InvalidQuery) {
            return null;
        }

        return new self($property, PermissionLevel::tryFrom($entry->string('permissionLevel')) ?? PermissionLevel::Unverified);
    }
}
