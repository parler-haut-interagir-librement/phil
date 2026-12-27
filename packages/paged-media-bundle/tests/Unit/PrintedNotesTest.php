<?php

declare(strict_types=1);

namespace Phil\PagedMediaBundle\Tests\Unit;

use Phil\FootnotesSidenotes\Note;
use Phil\FootnotesSidenotes\NoteOptions;
use Phil\FootnotesSidenotes\NoteResolver;
use Phil\FootnotesSidenotes\Numbering;
use Phil\FootnotesSidenotes\Placement;
use Phil\FootnotesSidenotes\ProblemKind;
use Phil\FootnotesSidenotes\Restart;
use Phil\FootnotesSidenotes\Stylesheet;
use Phil\PagedMediaBundle\Infrastructure\Notes\NotesPage;
use Phil\PagedMediaBundle\Infrastructure\Notes\PrintedNotes;
use Phil\Ujo\Document;
use Phil\Ujo\Html\HtmlRenderer;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrintedNotes::class)]
#[CoversClass(NotesPage::class)]
final class PrintedNotesTest extends TestCase
{
    public function testTheNotesGoToTheFootOfThePageWithBothSheets(): void
    {
        $printed = $this->printed()->page($this->document());

        self::assertStringContainsString('isPageNote', $printed->page->body);
        self::assertStringContainsString('data-note-label="1"', $printed->page->body);
        self::assertStringNotContainsString('isNotesList', $printed->page->body);
        self::assertSame([Stylesheet::Screen->contents(), Stylesheet::Print->contents()], $printed->page->stylesheets);
        self::assertSame('en', $printed->page->language);
        self::assertNull($printed->page->title);
        self::assertCount(1, $printed->resolution->notes);
    }

    public function testTheEngineMayNumberEachPage(): void
    {
        $printed = $this->printed()->page($this->document(), 'fr', countPerPage: true, title: 'Livre');

        self::assertSame([Stylesheet::Screen->contents(), Stylesheet::Print->contents(), Stylesheet::PrintPerPage->contents()], $printed->page->stylesheets);
        self::assertSame('fr', $printed->page->language);
        self::assertSame('Livre', $printed->page->title);
    }

    public function testAnotherPlacementIsThePrintersChoiceInTheLanguageOfThePage(): void
    {
        $printed = $this->printed()->page($this->document(), 'fr-CA', Placement::EndOfDocument);

        self::assertStringContainsString('isNotesList', $printed->page->body);
        self::assertStringNotContainsString('isPageNote', $printed->page->body);
        self::assertStringContainsString('Retour au renvoi', $printed->page->body);
    }

    public function testTheProblemsFoundAreGivenBack(): void
    {
        $printed = $this->printed()->page($this->document('nope'));

        self::assertCount(1, $printed->resolution->problemsOf(ProblemKind::MissingNote));
    }

    public function testNotesNumberedByChapterAreNumberedThroughInOneListAtTheEnd(): void
    {
        $options = new NoteOptions(Restart::Chapter, numbering: Numbering::lowerRoman());
        $printed = new PrintedNotes(new NoteResolver($options), HtmlRenderer::default());

        self::assertSame(['i', 'i'], $this->labels($printed->page($this->chapters())));
        self::assertSame(['i', 'i'], $this->labels($printed->page($this->chapters(), placement: Placement::EndOfSection)));
        self::assertSame(['i', 'ii'], $this->labels($printed->page($this->chapters(), placement: Placement::EndOfDocument)));
    }

    /**
     * @return list<string>
     */
    private function labels(NotesPage $printed): array
    {
        return array_map(static fn (Note $note): string => $note->label, $printed->resolution->notes);
    }

    private function chapters(): Document
    {
        return new Ujo()->decode((string) json_encode(['blocks' => [
            ['id' => 'h1', 'type' => 'header', 'data' => ['text' => 'One', 'level' => 1]],
            ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => 'Text<sup data-footnote="n1"></sup>']],
            ['id' => 'h2', 'type' => 'header', 'data' => ['text' => 'Two', 'level' => 1]],
            ['id' => 'p2', 'type' => 'paragraph', 'data' => ['text' => 'Text<sup data-footnote="n2"></sup>']],
            ['id' => 'f1', 'type' => 'footnote', 'data' => ['id' => 'n1', 'text' => 'The first note']],
            ['id' => 'f2', 'type' => 'footnote', 'data' => ['id' => 'n2', 'text' => 'The second note']],
        ]]));
    }

    private function printed(): PrintedNotes
    {
        return new PrintedNotes(new NoteResolver(), HtmlRenderer::default());
    }

    private function document(string $reference = 'n1'): Document
    {
        return new Ujo()->decode((string) json_encode(['blocks' => [
            ['id' => 'a', 'type' => 'paragraph', 'data' => ['text' => 'Text<sup data-footnote="'.$reference.'"></sup>']],
            ['id' => 'b', 'type' => 'footnote', 'data' => ['id' => 'n1', 'text' => 'The note']],
        ]]));
    }
}
