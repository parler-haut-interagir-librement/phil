<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Fixture;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * A rule of the house style that finds every word, standing for a rule the library does not know.
 */
final readonly class EveryWordRule implements RuleInterface
{
    #[Override]
    public function id(): string
    {
        return 'every-word';
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        foreach ($document->sentences() as [$paragraph, $position, $sentence]) {
            foreach ($sentence->words as $word) {
                yield new Finding($this->id(), $paragraph, $position, $word);
            }
        }
    }
}
