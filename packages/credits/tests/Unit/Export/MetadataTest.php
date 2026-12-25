<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit\Export;

use DateTimeImmutable;
use Phil\Credits\Contributor;
use Phil\Credits\Credits;
use Phil\Credits\Export\EpubCreator;
use Phil\Credits\Export\EpubCredits;
use Phil\Credits\Export\PdfCredits;
use Phil\Credits\Export\SchemaOrgCredits;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\Terms;
use Phil\Credits\Tests\Unit\Works;
use Phil\Epub\Book;
use Phil\Epub\Chapter;
use Phil\Epub\Creator;
use Phil\Epub\EpubWriter;
use Phil\Epub\Identifier;
use Phil\Epub\Metadata;
use Phil\PagedMedia\Pdf\Metadata as PdfMetadata;
use Phil\StructuredData\Graph;
use Phil\StructuredData\Type\CreativeWork;
use Phil\StructuredData\Validation\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[CoversClass(EpubCredits::class)]
#[CoversClass(EpubCreator::class)]
#[CoversClass(PdfCredits::class)]
#[CoversClass(SchemaOrgCredits::class)]
final class MetadataTest extends TestCase
{
    public function testAPersonIsInOneListOfTheEpub(): void
    {
        $credits = Works::full();

        self::assertEquals([['Ann Writer', ['aut', 'ctg'], 'Writer, Ann']], $this->epub(EpubCredits::creators($credits)));
        self::assertEquals([['Léo Trait', ['edt'], null], ['Sam Essai', [], null], ['Studio Boréal', ['pbl'], null]], $this->epub(EpubCredits::contributors($credits)));
    }

    public function testTheRoleOfACreatorComesFirst(): void
    {
        $named = Role::named(LocalizedText::of(['en' => 'Lead writer']), Relator::Author);
        $credits = Works::with(Works::by('Ann', Relator::Illustrator, Role::named(LocalizedText::of(['en' => 'Tester'])), Relator::Author, $named, Relator::Editor));

        $creator = EpubCredits::creators($credits)[0];
        self::assertSame(['aut', 'ill', 'edt'], $creator->roles);
        self::assertSame('aut', $creator->role());
        self::assertNull(EpubCredits::contributors(Works::with(Works::by('Sam', Role::named(LocalizedText::of(['en' => 'Tester'])))))[0]->role());

        $drawn = [Relator::Illustrator];
        self::assertSame(['ill', 'aut', 'edt'], EpubCredits::creators($credits, $drawn)[0]->roles);
        self::assertSame([], EpubCredits::contributors($credits, $drawn));
    }

    public function testTheAuthorOfAPdf(): void
    {
        $credits = Works::with(Works::by('Ann', Relator::Author), Works::by('Léo', Relator::Artist), Works::by('Zoé', Relator::Creator));

        self::assertSame('Ann; Zoé', PdfCredits::author($credits));
        self::assertSame('Léo', PdfCredits::author($credits, [Relator::Artist]));
        self::assertNull(PdfCredits::author($credits, [Relator::Editor]));
        self::assertSame('Ann; Zoé', new PdfMetadata(title: 'x', author: PdfCredits::author($credits))->author);
    }

    public function testThePropertiesOfAWork(): void
    {
        $ann = ['@type' => 'Person', 'name' => 'Ann Writer', 'url' => 'https://ann.example/'];

        self::assertSame([
            'author' => [['@type' => 'Role', 'roleName' => 'Lead writer', 'author' => $ann]],
            'contributor' => [
                ['@type' => 'Role', 'roleName' => 'Cartographer', 'contributor' => $ann],
                ['@type' => 'Role', 'roleName' => 'Playtester', 'contributor' => ['@type' => 'Person', 'name' => 'Sam Essai']],
            ],
            'editor' => [['@type' => 'Person', 'name' => 'Léo Trait']],
            'publisher' => [['@type' => 'Organization', 'name' => 'Studio Boréal']],
            'copyrightNotice' => '© 2027 Ann Writer',
            'copyrightYear' => 2027,
            'hasPart' => [
                ['@type' => 'CreativeWork', 'creditText' => 'Photo: Zoé / Nord'],
                [
                    '@type' => 'CreativeWork',
                    'name' => 'The Northern Coast',
                    'url' => 'https://maps.example/north',
                    'creditText' => 'Map by Zoé Carte.',
                    'copyrightNotice' => '© 2024 Zoé Carte',
                    'copyrightYear' => 2024,
                    'license' => 'https://creativecommons.org/licenses/by-sa/4.0/',
                ],
                ['@type' => 'CreativeWork', 'creditText' => 'Old font', 'license' => 'https://creativecommons.org/publicdomain/zero/1.0/'],
                ['@type' => 'CreativeWork', 'creditText' => 'A poem', 'copyrightNotice' => '© 1999 Poet', 'copyrightYear' => 1999],
            ],
        ], SchemaOrgCredits::properties(Works::full(), Terms::english()));
    }

    public function testEachRoleWithAPropertyOfItsOwn(): void
    {
        $roles = [
            'author' => Relator::Author,
            'creator' => Relator::Creator,
            'editor' => Relator::Editor,
            'translator' => Relator::Translator,
            'publisher' => Relator::Publisher,
            'producer' => Relator::Producer,
            'sponsor' => Relator::Sponsor,
            'funder' => Relator::Funder,
        ];
        $person = ['@type' => 'Person', 'name' => 'Ann'];

        self::assertSame(['creator' => [$person]], SchemaOrgCredits::properties(Works::with(Works::by('Ann', Relator::Creator)), Terms::english(), [Relator::Artist]));

        self::assertSame(array_map(static fn (): array => [$person], $roles), SchemaOrgCredits::properties(Works::with(Works::by('Ann', ...array_values($roles))), Terms::english()));
    }

    public function testAnOrganizationThatEdits(): void
    {
        $studio = ['@type' => 'Organization', 'name' => 'Studio'];
        $credits = Works::with(Works::by(Contributor::organization('Studio'), Relator::Editor));

        self::assertSame(['contributor' => [['@type' => 'Role', 'roleName' => 'Editor', 'contributor' => $studio]]], SchemaOrgCredits::properties($credits, Terms::english()));
        self::assertSame(['creator' => [$studio]], SchemaOrgCredits::properties($credits, Terms::english(), [Relator::Editor]));
    }

    public function testAPersonIsOnceUnderAProperty(): void
    {
        $credits = Works::with(Works::by('Ann', Relator::Artist, Relator::Illustrator), Works::by('Léo', Relator::Artist));
        $creators = [Relator::Artist, Relator::Illustrator];

        self::assertSame(
            ['creator' => [['@type' => 'Person', 'name' => 'Ann'], ['@type' => 'Person', 'name' => 'Léo']]],
            SchemaOrgCredits::properties($credits, Terms::english(), $creators),
        );
    }

    public function testCreditsWithoutAnythingToSay(): void
    {
        self::assertSame([], SchemaOrgCredits::properties(Credits::of(), Terms::english()));
        self::assertSame(['copyrightNotice' => '© Ann'], SchemaOrgCredits::properties(Credits::of(Rights::toConfirm('Ann')), Terms::english()));
    }

    public function testStructuredDataAcceptsTheProperties(): void
    {
        $work = CreativeWork::of('The Northern Coast')->withProperties(SchemaOrgCredits::properties(Works::full(), Terms::english()));

        self::assertSame([], new Validator()->validate(Graph::of($work))->errors());
    }

    public function testAnEpubTakesTheCredits(): void
    {
        $credits = Works::full();
        $creator = static fn (EpubCreator $one): Creator => new Creator($one->name, $one->role(), $one->fileAs);
        $book = new Book(new Metadata(
            'The Northern Coast',
            'en',
            Identifier::uuid('0b0ee1a5-6e63-4c1d-9a55-3f6a1a4bb001'),
            new DateTimeImmutable('2026-12-25T00:00:00Z'),
            array_map($creator, EpubCredits::creators($credits)),
            array_map($creator, EpubCredits::contributors($credits)),
            rights: $credits->rights->text(Terms::english()),
        ), [new Chapter('<h1>One</h1><p>Text.</p>', 'One')]);

        $path = sys_get_temp_dir().'/phil-credits-'.bin2hex(random_bytes(4)).'.epub';
        new EpubWriter()->write($book, $path);

        try {
            $package = (string) file_get_contents('zip://'.$path.'#'.$this->package($path));
            self::assertStringContainsString('Ann Writer', $package);
            self::assertStringContainsString('Studio Boréal', $package);
            self::assertStringContainsString('© 2027 Ann Writer. All rights reserved. Ask before copying.', $package);

            $epubcheck = getenv('EPUBCHECK');

            if (\is_string($epubcheck) && '' !== $epubcheck) {
                $process = new Process([$epubcheck, '--failonwarnings', $path], timeout: 120);
                $process->run();
                self::assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            }
        } finally {
            unlink($path);
        }
    }

    /**
     * @param list<EpubCreator> $creators
     *
     * @return list<array{string, list<string>, string|null}>
     */
    private function epub(array $creators): array
    {
        return array_map(static fn (EpubCreator $one): array => [$one->name, $one->roles, $one->fileAs], $creators);
    }

    private function package(string $path): string
    {
        self::assertSame(1, preg_match('/full-path="([^"]+)"/', (string) file_get_contents('zip://'.$path.'#META-INF/container.xml'), $match));

        return $match[1];
    }
}
