<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * What the import does, or did, with one item: the line of the preview, and of the report.
 */
enum Action: string
{
    /** The item is created on the target site. */
    case Create = 'create';

    /** The item, received before, is updated on the target site. */
    case Update = 'update';

    /** The item, received before, is kept as the target site has it; the links point to it. */
    case Keep = 'keep';

    /** The item is one the target site already has; the links point to it. */
    case Link = 'link';

    /** The item stays behind, by the rules; the links to it are reported. */
    case Skip = 'skip';

    /** The item was to be attached, but the target site has none; the links to it are reported. */
    case Missing = 'missing';

    /** The item is pointed to but not in the package, and the target site never received it; the links to it are reported. */
    case Unresolved = 'unresolved';

    /**
     * Whether the item is on the target site after the import, so that the links to it point there.
     */
    public function arrives(): bool
    {
        return match ($this) {
            self::Create, self::Update, self::Keep, self::Link => true,
            self::Skip, self::Missing, self::Unresolved => false,
        };
    }

    /**
     * Whether the import writes the item on the target site.
     */
    public function writes(): bool
    {
        return self::Create === $this || self::Update === $this;
    }
}
