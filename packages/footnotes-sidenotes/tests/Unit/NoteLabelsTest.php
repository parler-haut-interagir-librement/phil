<?php

declare(strict_types=1);

namespace Phil\FootnotesSidenotes\Tests\Unit;

use Phil\FootnotesSidenotes\NoteLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteLabels::class)]
final class NoteLabelsTest extends TestCase
{
    public function testTheEnglishNames(): void
    {
        $labels = NoteLabels::english();

        self::assertSame('Notes', $labels->title);
        self::assertSame('Note iv', $labels->referenceName('iv'));
        self::assertSame('Back to reference iv', $labels->backlinkName('iv', 1, false));
        self::assertSame('Back to reference iv, occurrence 2', $labels->backlinkName('iv', 2, true));
        self::assertSame('Show note iv', $labels->toggleName('iv'));
    }

    public function testTheFrenchNames(): void
    {
        $labels = NoteLabels::french();

        self::assertSame('Notes', $labels->title);
        self::assertSame('Note 3', $labels->referenceName('3'));
        self::assertSame('Retour au renvoi 3', $labels->backlinkName('3', 1, false));
        self::assertSame('Retour au renvoi 3, occurrence 2', $labels->backlinkName('3', 2, true));
        self::assertSame('Afficher la note 3', $labels->toggleName('3'));
    }

    /**
     * @param list<string> $names the title, a reference, a backlink, a repeated backlink and a toggle
     */
    #[TestWith(['es', ['Notas', 'Nota 3', 'Volver a la referencia 3', 'Volver a la referencia 3, aparición 2', 'Mostrar la nota 3']])]
    #[TestWith(['de', ['Anmerkungen', 'Anmerkung 3', 'Zurück zu Verweis 3', 'Zurück zu Verweis 3, Vorkommen 2', 'Anmerkung 3 zeigen']])]
    #[TestWith(['it', ['Note', 'Nota 3', 'Torna al richiamo 3', 'Torna al richiamo 3, occorrenza 2', 'Mostra la nota 3']])]
    #[TestWith(['pt', ['Notas', 'Nota 3', 'Voltar à referência 3', 'Voltar à referência 3, ocorrência 2', 'Mostrar a nota 3']])]
    public function testTheNamesOfTheOtherLanguages(string $locale, array $names): void
    {
        $labels = NoteLabels::forLocale($locale);

        self::assertSame($names, [$labels->title, $labels->referenceName('3'), $labels->backlinkName('3', 1, false), $labels->backlinkName('3', 2, true), $labels->toggleName('3')]);
    }

    public function testEachLanguageIsGivenDirectly(): void
    {
        self::assertSame(
            ['Mostrar la nota 1', 'Anmerkung 1 zeigen', 'Mostra la nota 1', 'Mostrar a nota 1'],
            array_map(static fn (NoteLabels $labels): string => $labels->toggleName('1'), [NoteLabels::spanish(), NoteLabels::german(), NoteLabels::italian(), NoteLabels::portuguese()]),
        );
    }

    #[TestWith(['fr', 'Retour au renvoi 1'])]
    #[TestWith(['FR-ca', 'Retour au renvoi 1'])]
    #[TestWith(['fr_BE', 'Retour au renvoi 1'])]
    #[TestWith(['en', 'Back to reference 1'])]
    #[TestWith(['es-MX', 'Volver a la referencia 1'])]
    #[TestWith(['DE-at', 'Zurück zu Verweis 1'])]
    #[TestWith(['it_CH', 'Torna al richiamo 1'])]
    #[TestWith(['pt_BR', 'Voltar à referência 1'])]
    #[TestWith(['nl', 'Back to reference 1'])]
    #[TestWith(['fry', 'Back to reference 1'])]
    #[TestWith(['est', 'Back to reference 1'])]
    #[TestWith(['', 'Back to reference 1'])]
    public function testALocaleFindsItsLabels(string $locale, string $expected): void
    {
        self::assertSame($expected, NoteLabels::forLocale($locale)->backlinkName('1', 1, false));
    }
}
