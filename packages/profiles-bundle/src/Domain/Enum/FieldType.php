<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Enum;

/**
 * What a field of the profile holds.
 *
 * - `Line`: a text on one line.
 * - `Text`: a text of several lines.
 * - `Url`: a web address, kept in its canonical form.
 * - `Choice`: one of the values its definition lists.
 */
enum FieldType: string
{
    case Line = 'line';
    case Text = 'text';
    case Url = 'url';
    case Choice = 'choice';

    /**
     * Whether the directory may filter on the field: a short value compared whole, never a text or an address.
     */
    public function isFilterable(): bool
    {
        return self::Line === $this || self::Choice === $this;
    }
}
