<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\LongWords;
use Phil\EasyRead\Rule\NumbersAsWords;
use Phil\EasyRead\Rule\ParagraphLength;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Rule\SpecialCharacters;

/**
 * Runs the rules over a text, in the manner of a prose linter such as Vale: measurable rules that each point at a
 * sentence, rather than one readability score.
 *
 * The default rules are the length of sentences and paragraphs, long words, the passive voice, words in capitals, and,
 * in easy read, numbers in words and special characters. An application passes its own list to drop one, change a
 * limit or add a rule of its house style.
 */
final readonly class Checker
{
    /** @var list<RuleInterface> */
    private array $rules;

    /**
     * @param list<RuleInterface>|null $rules the rules to run, in order; null for the default rules
     */
    public function __construct(?array $rules = null)
    {
        $rules ??= [new SentenceLength(), new ParagraphLength(), new LongWords(), new PassiveVoice(), new Capitals(), new NumbersAsWords(), new SpecialCharacters()];
        $ids = [];

        foreach ($rules as $rule) {
            $id = $rule->id();

            if (1 !== preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $id) || \in_array($id, $ids, true)) {
                throw InvalidVersion::because('The identifier of a rule is 1 to 40 lowercase letters, digits or "-", starting with a letter, and unique among the rules.');
            }

            $ids[] = $id;
        }

        $this->rules = $rules;
    }

    /**
     * The identifiers of the rules, in order.
     *
     * @return list<string>
     */
    public function ruleIds(): array
    {
        return array_map(static fn (RuleInterface $rule): string => $rule->id(), $this->rules);
    }

    /**
     * Checks the text at that level, for that locale. The rules read the language of the locale, `fr` of `fr-CA`.
     *
     * @throws InvalidVersion when the text or the locale is out of bounds; see Text::body() and Identifier::locale()
     */
    public function check(string $text, Level $level, string $locale): Report
    {
        $language = Identifier::language($locale);
        $document = Document::parse(Text::body($text));
        $findings = [];
        $truncated = false;

        foreach ($this->rules as $rule) {
            foreach ($rule->check($document, $level, $language) as $finding) {
                if (\count($findings) >= Report::MAX_FINDINGS) {
                    $truncated = true;

                    break 2;
                }

                $findings[] = $finding;
            }
        }

        return new Report($level, $locale, $findings, \count($document->paragraphs), $document->countSentences(), $document->countWords(), $truncated);
    }
}
