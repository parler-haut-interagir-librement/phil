<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Verbs that look passive, in French and in English, at both levels: a form of "être" or "to be" followed by a
 * participle, an adverb such as "pas" or "not" allowed between them. The active voice says who does what.
 *
 * It is a heuristic on the shape of words, not a grammar: in French, the verbs of motion that take "être" ("il est
 * parti") and adjectives that end like a participle ("elle est ravie", "it is crowded") are found too, and a
 * justification keeps them; common words that only look like a participle, such as "ici", "petit", "open" or "often",
 * are left out. Other languages find nothing.
 */
final readonly class PassiveVoice implements RuleInterface
{
    public const string ID = 'passive-voice';

    private const string BEFORE = '(?<![\p{L}\p{N}])';

    private const string AFTER = '(?![\p{L}\p{N}])';

    /** @var array<string, string> */
    private const array PATTERNS = [
        'fr' => '(?:suis|es|est|sommes|êtes|sont|été|étais|était|étions|étiez|étaient|serai|seras|sera|serons|serez|seront|serais|serait|serions|seriez|seraient|sois|soit|soyons|soyez|soient|être|fut|furent)'
            .'(?:\s+(?:pas|plus|jamais|bien|déjà|souvent|toujours|aussi|parfois))?'
            .'\s+(?!(?:ici|aussi|ainsi|parmi|midi|lundi|mardi|mercredi|jeudi|vendredi|samedi|merci|souci|jolie?s?|petite?s?|gratuite?s?)(?![\p{L}\p{N}]))'
            .'\p{L}+(?:ée?s?|ie?s?|ue?s?|ite?s?|erte?s?|inte?s?)',
        'en' => '(?:am|is|are|was|were|be|been|being)'
            .'(?:\s+(?:not|never|always|often|already|also|just|usually|sometimes))?'
            .'\s+(?!(?:open|often|even|then|when|seven|ten|eleven|children|women|men|citizen|kitchen|garden|chicken|wooden|golden|sudden|token|need|indeed)(?![\p{L}\p{N}]))'
            .'(?:\p{L}{2,}(?:ed|en)|made|paid|held|told|found|kept|left|sold|sent|built|done|put|set|read|said|brought|bought|caught|taught|thought|heard|meant|lost|won|run|shut|cut|hit|hurt|led|fed|met)',
    ];

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        $pattern = self::PATTERNS[$language] ?? null;

        if (null === $pattern) {
            return;
        }

        foreach ($document->sentences() as [$p, $s, $sentence]) {
            preg_match_all('/'.self::BEFORE.$pattern.self::AFTER.'/iu', $sentence->text, $matches);

            foreach ($matches[0] as $match) {
                yield new Finding(self::ID, $p, $s, $match);
            }
        }
    }
}
