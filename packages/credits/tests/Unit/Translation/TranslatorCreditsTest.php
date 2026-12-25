<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit\Translation;

use Phil\Credits\Credit;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;
use Phil\Credits\Translation\TranslatorCredits;
use Phil\TranslationBundle\Application\Credit as TranslationCredit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TranslatorCredits::class)]
final class TranslatorCreditsTest extends TestCase
{
    public function testEachPersonIsNamedForWhatTheyDid(): void
    {
        $group = TranslatorCredits::group([
            new TranslationCredit('Ann', 3, 0),
            new TranslationCredit("Le\u{0301}o\n", 0, 1),
            new TranslationCredit('Zoé', 1, 1),
            new TranslationCredit('Nobody', 0, 0),
            new TranslationCredit(" \u{200B}", 2, 0),
            new TranslationCredit(str_repeat('é', 250), 1, 0),
        ]);
        $terms = Terms::french();

        self::assertSame(['translation', StandardGroup::Translation], [$group->id, $group->heading]);
        self::assertSame([
            ['Ann', ['Traduction']],
            ['Léo', ['Révision de la traduction']],
            ['Zoé', ['Traduction', 'Révision de la traduction']],
            [str_repeat('é', 200), ['Traduction']],
        ], array_map(static fn (Credit $credit): array => [$credit->contributor->name, array_map(static fn (Role $role): string => $role->text($terms), $credit->roles)], $group->credits));
        self::assertSame(Relator::Translator, $group->credits[0]->roles[0]->relator);
        self::assertNull($group->credits[1]->roles[0]->relator);
        self::assertSame('Translation reviewer', $group->credits[1]->roles[0]->text(Terms::english()));
    }

    public function testAnotherIdAndHeading(): void
    {
        $heading = LocalizedText::of(['en' => 'In Spanish']);
        $group = TranslatorCredits::group([], 'translation-es', $heading);

        self::assertSame(['translation-es', $heading, []], [$group->id, $group->heading, $group->credits]);
    }
}
