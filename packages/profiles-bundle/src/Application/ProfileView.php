<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Application;

/**
 * A profile as one viewer sees it: only the parts and the fields whose audience admits them.
 */
final readonly class ProfileView
{
    /**
     * @param list<ShownLink>           $links
     * @param array<string, ShownField> $fields by name, in the order the application declares them
     */
    public function __construct(
        public string $member,
        public string $displayName,
        public ?string $pronouns,
        public ?string $bio,
        public array $links,
        public array $fields,
        public bool $own,
    ) {
    }
}
