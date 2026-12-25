<?php

declare(strict_types=1);

namespace Phil\Credits\Translation;

use Phil\Credits\Contributor;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Text;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;
use Phil\TranslationBundle\Application\Credit as TranslationCredit;

/**
 * The people phil/translation-bundle thanks for the translation of a document, as a group of the credits: those who
 * translated, those who reviewed, and those who did both, each named for what they did.
 */
final class TranslatorCredits
{
    /**
     * @param iterable<TranslationCredit> $credits what `Translations::credits()` gives for one language
     * @param string                      $id      another id for each language when the page credits several
     * @param LocalizedText|null          $heading « Translation » when null
     *
     * @throws InvalidCredits when the id is not one, or there are over 5,000 people
     */
    public static function group(iterable $credits, string $id = 'translation', ?LocalizedText $heading = null): CreditGroup
    {
        $lines = [];

        foreach ($credits as $credit) {
            $name = Text::clean($credit->name, Contributor::NAME);
            $roles = [
                ...($credit->translated > 0 ? [Role::of(Relator::Translator)] : []),
                ...($credit->reviewed > 0 ? [self::reviewer()] : []),
            ];

            if ('' !== $name && [] !== $roles) {
                $lines[] = Credit::of(Contributor::person($name), $roles);
            }
        }

        return CreditGroup::of($id, $heading ?? StandardGroup::Translation, $lines);
    }

    /**
     * Without a MARC code: its « reviewer » writes about a published work.
     */
    private static function reviewer(): Role
    {
        return Role::named(LocalizedText::of(['en' => 'Translation reviewer', 'fr' => 'Révision de la traduction']));
    }
}
