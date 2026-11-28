<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidFramework;

/**
 * A typed link from one competency of a framework to another, beside the tree: the origin precedes the destination, is
 * an exact match of it, is replaced by it… A competency is never associated with itself.
 */
final readonly class Association
{
    public function __construct(
        public string $originId,
        public AssociationType $type,
        public string $destinationId,
    ) {
        foreach (['origin' => $originId, 'destination' => $destinationId] as $end => $id) {
            $problem = Text::identifierProblem($id);

            if (null !== $problem) {
                throw InvalidFramework::because(\sprintf('the %s of an association %s', $end, $problem));
            }
        }

        if ($originId === $destinationId) {
            throw InvalidFramework::because(\sprintf('the competency "%s" is associated with itself', $originId));
        }
    }

    /**
     * @internal the key that tells two equal associations apart from the others
     */
    public function key(): string
    {
        return $this->originId."\n".$this->type->value."\n".$this->destinationId;
    }
}
