<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\ValueObject;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;

/**
 * What a glossary says of one term: its slug, its label — the spelling the glossary keeps —, its definition, the other
 * spellings that link to it (synonyms, plurals, abbreviations), the spellings to correct into the label, the expansion
 * of an abbreviation, whether the case counts, and whether texts link to it on their own.
 *
 * A linked spelling compares without case unless the term says the case counts, as `BAnQ` or `NASA`; a spelling to
 * correct always compares as written, so that `BANQ` is corrected while `BAnQ` is not.
 */
final readonly class GlossaryEntry
{
    /** The most other spellings, and the most spellings to correct, of one term. */
    public const int MAX_SPELLINGS = 50;

    public const int MAX_DEFINITION_LENGTH = 10_000;

    /**
     * @param list<Spelling> $forms       the other spellings that link to the term, the label left out
     * @param list<Spelling> $discouraged the spellings corrected into the label
     */
    private function __construct(
        public TermSlug $slug,
        public Spelling $label,
        public string $definition,
        public array $forms,
        public array $discouraged,
        public ?Spelling $expansion,
        public bool $caseSensitive,
        public bool $autoLink,
    ) {
    }

    /**
     * @param ?string      $slug        the slug, derived from the label in the locale when null
     * @param list<string> $forms
     * @param list<string> $discouraged
     */
    public static function create(
        ?string $slug,
        string $label,
        string $definition,
        array $forms = [],
        array $discouraged = [],
        ?string $expansion = null,
        bool $caseSensitive = false,
        bool $autoLink = true,
        string $locale = 'en',
    ): self {
        $label = Spelling::of($label);
        $definition = trim($definition);

        if (!mb_check_encoding($definition, 'UTF-8') || '' === $definition || mb_strlen($definition) > self::MAX_DEFINITION_LENGTH) {
            throw InvalidTerm::because(\sprintf('The definition of "%s" is valid UTF-8 of 1 to %d characters.', $label->text, self::MAX_DEFINITION_LENGTH));
        }

        $linked = [$label->key($caseSensitive) => true];
        $kept = [];

        foreach (self::spellings($forms, $label) as $form) {
            if (!isset($linked[$form->key($caseSensitive)])) {
                $linked[$form->key($caseSensitive)] = true;
                $kept[] = $form;
            }
        }

        $exact = [$label->text => true];

        foreach ($kept as $form) {
            $exact[$form->text] = true;
        }

        $corrected = [];

        foreach (self::spellings($discouraged, $label) as $form) {
            if (isset($exact[$form->text])) {
                throw InvalidTerm::because(\sprintf('"%s" is both a spelling of "%s" and a spelling to correct.', $form->text, $label->text));
            }

            $corrected[$form->text] = $form;
        }

        return new self(
            null === $slug ? TermSlug::fromLabel($label->text, $locale) : TermSlug::of($slug),
            $label,
            $definition,
            $kept,
            array_values($corrected),
            null === $expansion || '' === trim($expansion) ? null : Spelling::of($expansion),
            $caseSensitive,
            $autoLink,
        );
    }

    /**
     * The spellings that link to the term: its label first, then its other spellings.
     *
     * @return non-empty-list<Spelling>
     */
    public function linkedSpellings(): array
    {
        return [$this->label, ...$this->forms];
    }

    /**
     * @param list<string> $texts
     *
     * @return list<Spelling>
     */
    private static function spellings(array $texts, Spelling $label): array
    {
        if (\count($texts) > self::MAX_SPELLINGS) {
            throw InvalidTerm::because(\sprintf('"%s" has more than %d spellings of one kind.', $label->text, self::MAX_SPELLINGS));
        }

        return array_map(Spelling::of(...), $texts);
    }
}
