<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Benchmark;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayout\LayoutJudge;

/**
 * The hot paths of an edit form: a layout of five hundred placements in ten tabs, a third of them shown under a
 * condition and a third locked under another, read from its definition and judged on a full submission.
 */
final readonly class FieldLayoutBench
{
    /** @var array<string, mixed> */
    private array $definition;

    private FieldLayout $layout;

    /** @var array<string, mixed> */
    private array $submitted;

    public function __construct()
    {
        $tabs = [];
        $submitted = [];

        for ($t = 0; $t < 10; ++$t) {
            $fields = [];

            for ($i = 0; $i < 50; ++$i) {
                $n = $t * 50 + $i;
                $field = ['field' => 'f'.$n, 'width' => 1 + $n % 4];

                if ($n > 0 && 1 === $n % 3) {
                    $field['visible_when'] = ['and' => [['!=' => [['var' => 'f'.($n - 1)], 'hide']], ['var' => 'is_staff']]];
                }

                if (2 === $n % 3) {
                    $field['editable_when'] = ['or' => [['var' => 'is_staff'], ['in' => [['var' => 'role'], ['editor', 'owner']]]]];
                }

                $fields[] = $field;
                $submitted['f'.$n] = 'value '.$n;
            }

            $tabs[] = ['name' => 'tab'.$t, 'label' => 'Tab '.$t, 'fields' => $fields];
        }

        $this->definition = ['context' => ['is_staff', 'role'], 'tabs' => $tabs];
        $this->layout = new ArrayLayoutReader()->read($this->definition);
        $this->submitted = $submitted;
    }

    public function benchReadFiveHundredPlacements(): int
    {
        return \count(new ArrayLayoutReader()->read($this->definition)->placements());
    }

    public function benchJudgeFiveHundredPlacements(): int
    {
        return \count(new LayoutJudge()->judge($this->layout, $this->submitted, [], ['is_staff' => true, 'role' => 'editor'])->values);
    }
}
