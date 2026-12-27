<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\Action;

/**
 * What becomes of one item of the archive: the line of the preview. The value is a stable name an application translates.
 */
enum Outcome: string
{
    case Created = 'created';

    case Updated = 'updated';

    /** Received before, and nothing a reader sees changes: left alone. */
    case Unchanged = 'unchanged';

    /** Received before, and kept as the target site has it, by the rules. */
    case Kept = 'kept';

    /** The target site's own record, to which the links point. */
    case Linked = 'linked';

    /** Left behind, by the rules. */
    case Skipped = 'skipped';

    /** To be attached, but the target site has no such record: choose one with `Matches`. */
    case Missing = 'missing';

    /** Pointed to, but neither in the archive nor on the target site: choose a record with `Matches`. */
    case Absent = 'absent';

    /** In error, and left out: its issues say why. */
    case Invalid = 'invalid';

    /** Under an item in error, at any depth, and left out with it: `PreviewLine::$heldBy` is the item to correct. */
    case Held = 'held';

    /** In the archive, but no item imported leads to it. */
    case Unreached = 'unreached';

    public static function of(Action $action): self
    {
        return match ($action) {
            Action::Create => self::Created,
            Action::Update => self::Updated,
            Action::Keep => self::Kept,
            Action::Link => self::Linked,
            Action::Skip => self::Skipped,
            Action::Missing => self::Missing,
            Action::Unresolved => self::Absent,
        };
    }
}
