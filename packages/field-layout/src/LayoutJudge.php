<?php

declare(strict_types=1);

namespace Phil\FieldLayout;

use Phil\FormLogic\Contract\Expression;
use Phil\FormLogic\Evaluation\Evaluator;

/**
 * Decides a submission on the server, whatever the browser showed, locked or sent.
 *
 * The placements are decided in reading order. A placement whose visibility condition does not hold is hidden: it is
 * neither validated nor written, and the conditions after it read it as null, as the browser does; when it is always
 * saved and editable, its submitted value is validated and written all the same. A shown placement whose editability
 * condition does not hold is read-only: its stored value is kept and read by the conditions after it, whatever was
 * submitted. A shown, editable placement is validated and written with its submitted value; a handle the submission
 * leaves out keeps its stored value and is neither validated nor written. Nothing is written that is not validated.
 *
 * The context variables are read from the context given, by the names the layout declares; any other key is ignored.
 */
final readonly class LayoutJudge
{
    public function __construct(private Evaluator $evaluator = new Evaluator())
    {
    }

    /**
     * @param array<array-key, mixed> $submitted the values the browser sent, by handle
     * @param array<array-key, mixed> $stored    the values stored before this submission, by handle
     * @param array<array-key, mixed> $context   the values of the context variables, by name
     */
    public function judge(FieldLayout $layout, array $submitted, array $stored = [], array $context = []): Decision
    {
        $data = [];

        foreach ($layout->context as $name) {
            $data[$name] = $context[$name] ?? null;
        }

        $states = [];
        $values = [];

        foreach ($layout->placements() as $handle => $placement) {
            $editable = $this->holds($placement->editableWhen, $data);
            $written = $editable && \array_key_exists($handle, $submitted);

            if (!$this->holds($placement->visibleWhen, $data)) {
                // Its handle stays out of the data: the rules after it read it as null.
                $states[$handle] = PlacementState::Hidden;

                if ($written && $placement->alwaysSave) {
                    $values[$handle] = $submitted[$handle];
                }

                continue;
            }

            $states[$handle] = $editable ? PlacementState::Editable : PlacementState::ReadOnly;
            $data[$handle] = $written ? $submitted[$handle] : $stored[$handle] ?? null;

            if ($written) {
                $values[$handle] = $submitted[$handle];
            }
        }

        return new Decision($states, $values);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function holds(?Expression $condition, array $data): bool
    {
        return !$condition instanceof Expression || $this->evaluator->holds($condition, $data);
    }
}
