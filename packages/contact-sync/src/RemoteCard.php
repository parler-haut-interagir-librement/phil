<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * A card as the server holds it: its path in the address book, the entity tag of this version, and its vCard text,
 * which `VCardReader` reads into a `ContactCard`.
 */
final readonly class RemoteCard
{
    public function __construct(
        public string $href,
        public string $etag,
        public string $vcard,
    ) {
    }

    /**
     * Whether the card can be written and deleted: a weak entity tag, `W/"…"`, still tells that a card changed, but
     * satisfies no `If-Match`. Show such a card as read-only.
     */
    public function hasStrongEtag(): bool
    {
        return !str_starts_with($this->etag, 'W/');
    }
}
