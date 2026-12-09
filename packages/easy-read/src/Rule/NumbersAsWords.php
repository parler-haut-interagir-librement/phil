<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Numbers written in words, in easy read only: the easy-to-read rules ask for digits, "3" rather than "trois". A part
 * of a compound counts, as in "vingt-deux".
 *
 * Words that are numbers only sometimes are left out: "un", "une" and "one", which are also articles and pronouns, and
 * "neuf", which is also "new". Other languages find nothing.
 */
final readonly class NumbersAsWords implements RuleInterface
{
    public const string ID = 'numbers-as-words';

    /** @var array<string, list<string>> */
    private const array WORDS = [
        'fr' => ['deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'vingt', 'vingts', 'trente', 'quarante', 'cinquante', 'soixante', 'septante', 'huitante', 'nonante', 'cent', 'cents', 'mille', 'million', 'millions', 'milliard', 'milliards'],
        'en' => ['two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety', 'hundred', 'hundreds', 'thousand', 'thousands', 'million', 'millions', 'billion', 'billions'],
    ];

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        $words = self::WORDS[$language] ?? null;

        if (Level::EasyRead !== $level || null === $words) {
            return;
        }

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            foreach ($sentence->words as $word) {
                // The words looked for are ASCII: an ASCII lowercase is enough to compare them.
                if ([] !== array_intersect(explode('-', strtolower($word)), $words)) {
                    yield new Finding(self::ID, $p, $s, $word);
                }
            }
        }
    }
}
