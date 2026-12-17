<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use InvalidArgumentException;

/**
 * A body that is not written in the syntax of the templates, or that names what its template does not declare, with
 * the line of the body, counted from 1, where it goes wrong: `$bodyLine`, and what is wrong there: `$why`. In a UJO
 * body, the line is that of the text of the block `$why` names.
 */
final class InvalidSyntax extends InvalidArgumentException implements ContentTemplatesExceptionInterface
{
    public function __construct(
        public readonly int $bodyLine,
        public readonly string $why,
    ) {
        parent::__construct(\sprintf('Line %d: %s.', $bodyLine, $why));
    }

    public static function at(int $line, string $why): self
    {
        return new self($line, $why);
    }
}
