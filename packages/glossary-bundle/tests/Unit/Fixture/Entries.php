<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Fixture;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

/**
 * A small glossary of a library: a general identifier and its thirteen-digit format, an institution whose case counts,
 * and an abbreviation holding an ampersand.
 */
final class Entries
{
    /**
     * @return list<GlossaryEntry>
     */
    public static function library(): array
    {
        return [
            GlossaryEntry::create(null, 'ISBN', 'The identifier of a book.', ['ISBNs'], expansion: 'International Standard Book Number'),
            GlossaryEntry::create(null, 'ISBN-13', 'The thirteen-digit format of the ISBN.'),
            GlossaryEntry::create(null, 'BAnQ', 'Bibliothèque et Archives nationales du Québec.', discouraged: ['BANQ', 'Banq'], caseSensitive: true),
            GlossaryEntry::create('r-d', 'R&D', 'Research and development.'),
        ];
    }
}
