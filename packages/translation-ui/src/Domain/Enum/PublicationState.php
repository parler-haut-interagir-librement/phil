<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Enum;

/**
 * What the public reads of a content in a language. A fact, never an opinion on what a law asks for.
 */
enum PublicationState: string
{
    /** Every text is written in the language. */
    case Complete = 'complete';
    /** Nothing is missing, but some texts come from the parent language: `fr` read in `fr-CA`. */
    case Inherited = 'inherited';
    case Partial = 'partial';
    case None = 'none';
    /** The content is not meant to be published in the language. */
    case NotPlanned = 'not-planned';
}
