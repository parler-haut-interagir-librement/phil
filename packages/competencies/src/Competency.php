<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidFramework;
use Phil\Url\Url;

/**
 * A competency of a framework: its stable identifier, its name, the identifier of its parent in the tree (none for a
 * root), the code people read (`2.1.3`), its description, the absolute URL that identifies it outside the
 * application, and the rule that makes it proficient from its children — all of them by default.
 */
final readonly class Competency
{
    public const int MAX_NAME_BYTES = 4000;

    public const int MAX_CODE_BYTES = 64;

    public const int MAX_DESCRIPTION_BYTES = 20_000;

    public AggregationRule $rule;

    public function __construct(
        public string $id,
        public string $name,
        public ?string $parentId = null,
        public string $code = '',
        public string $description = '',
        public ?Url $uri = null,
        ?AggregationRule $rule = null,
    ) {
        $problem = Text::identifierProblem($id);

        if (null !== $problem) {
            throw InvalidFramework::because(\sprintf('the identifier of a competency %s', $problem));
        }

        $problem = null === $parentId ? null : Text::identifierProblem($parentId);
        $problem = null === $problem ? null : 'the identifier of its parent '.$problem;
        $problem ??= $this->textProblem('name', $name, self::MAX_NAME_BYTES, true);
        $problem ??= $this->textProblem('code', $code, self::MAX_CODE_BYTES, false);
        $problem ??= $this->textProblem('description', $description, self::MAX_DESCRIPTION_BYTES, false);

        if (null !== $problem) {
            throw InvalidFramework::because(\sprintf('in the competency "%s", %s', $id, $problem));
        }

        $this->rule = $rule ?? AggregationRule::all();
    }

    private function textProblem(string $what, string $value, int $max, bool $required): ?string
    {
        $problem = Text::textProblem($value, $max, $required);

        return null === $problem ? null : \sprintf('the %s %s', $what, $problem);
    }
}
