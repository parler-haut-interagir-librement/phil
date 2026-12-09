<?php

declare(strict_types=1);

namespace Phil\EasyRead\Contract;

use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * One measurable rule of writing, run over a document. A rule says where to look again, never whether the text is
 * understood: that is for the readers to say.
 */
interface RuleInterface
{
    /**
     * The rule's identifier, 1 to 40 lowercase ASCII letters, digits or `-`, starting with a letter, unique among the
     * rules of a checker; the findings carry it, and a justification names it.
     */
    public function id(): string;

    /**
     * What the rule finds in the document at that level, for a text in that language (`fr`, `en`…). A rule that knows
     * nothing of the language finds nothing.
     *
     * @return iterable<Finding>
     */
    public function check(Document $document, Level $level, string $language): iterable;
}
