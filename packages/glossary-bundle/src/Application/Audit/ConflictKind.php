<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Audit;

/**
 * Why two terms of a glossary get in each other's way.
 */
enum ConflictKind: string
{
    /** Two terms link from the same spelling: only the first by slug receives the links. */
    case SharedSpelling = 'shared_spelling';

    /** A spelling one term corrects is a spelling another term links from: correcting it changes which term links. */
    case CorrectedSpellingLinks = 'corrected_spelling_links';
}
