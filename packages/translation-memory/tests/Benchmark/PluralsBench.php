<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Tests\Benchmark;

use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\TranslationMemory\Check\Checked;
use Phil\TranslationMemory\Check\Plurals;
use Phil\TranslationMemory\LanguageTag;

/**
 * The plural check runs on every segment a translator saves: the categories of the target language are probed in ICU
 * the first time, then kept. A hundred segments in Polish are measured, the probe made once per iteration at most.
 */
final readonly class PluralsBench
{
    private Plurals $check;

    private LanguageTag $english;

    private LanguageTag $polish;

    public function __construct()
    {
        $this->check = new Plurals();
        $this->english = LanguageTag::of('en');
        $this->polish = LanguageTag::of('pl');
    }

    #[Revs(10)]
    #[Iterations(3)]
    public function benchCheckAHundredSegments(): void
    {
        for ($i = 0; $i < 100; ++$i) {
            $this->check->check(new Checked(
                '{count, plural, one {# goblin} other {# goblins}} hide behind the door.',
                '{count, plural, one {# gobliny} few {# gobliny} many {# goblinów} other {# goblina}} chowa się za drzwiami.',
                $this->english,
                $this->polish,
            ));
        }
    }
}
