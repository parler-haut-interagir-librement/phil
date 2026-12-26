<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Closure;
use Phil\CreationDisclosure\GenerativeAi;
use Phil\CreationDisclosure\Part;
use Phil\Credits\Exception\MissingTerms;
use Phil\Credits\Relator;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Terms::class)]
#[CoversClass(MissingTerms::class)]
#[CoversClass(Relator::class)]
final class TermsTest extends TestCase
{
    /**
     * Read on https://www.loc.gov/marc/relators/relacode.html on 25 December 2026, for the codes of the enum.
     */
    private const string MARC = 'act=actor, adi=art director, adp=adapter, anm=animator, ann=annotator, ard=artistic director, arr=arranger, art=artist, '
        .'aud=author of dialog, aue=audio engineer, aup=audio producer, aus=screenwriter, aut=author, bka=book artist, bkd=book designer, '
        .'bkp=book producer, blw=blurb writer, cad=casting director, chr=choreographer, cll=calligrapher, clr=colorist, cmp=composer, '
        .'cnd=conductor, cng=cinematographer, com=compiler, cov=cover designer, cre=creator, csl=consultant, cst=costume designer, '
        .'ctb=contributor, ctg=cartographer, cur=curator, dnc=dancer, drt=director, dsr=designer, edd=editorial director, edt=editor, '
        .'egr=engraver, exp=expert, flm=film editor, fnd=funder, gdv=game developer, gst=guest, hst=host, ill=illustrator, ink=inker, '
        .'itr=instrumentalist, ive=interviewee, ivr=interviewer, lgd=lighting designer, ltr=letterer, lyr=lyricist, mka=makeup artist, '
        .'mod=moderator, msd=musical director, mus=musician, mxe=mixing engineer, nrt=narrator, orm=organizer, pbl=publisher, '
        .'pdr=project director, pfr=proofreader, pht=photographer, pmn=production manager, pnc=penciller, prf=performer, prg=programmer, '
        .'pro=producer, prt=printer, rce=recording engineer, res=researcher, rxa=remix artist, sad=scientific advisor, scl=sculptor, '
        .'sds=sound designer, sgd=stage director, sng=singer, spk=speaker, spn=sponsor, std=set designer, stl=storyteller, '
        .'stm=stage manager, swd=software developer, tad=technical advisor, tcd=technical director, trc=transcriber, trl=translator, '
        .'tyd=type designer, tyg=typographer, vac=voice actor, vdg=videographer, vfx=visual effects provider, wat=writer of added text, '
        .'waw=writer of afterword, wfw=writer of foreword, win=writer of introduction, wpr=writer of preface';

    public function testEachRoleIsTheOneOfItsMarcCode(): void
    {
        $terms = Terms::english();
        $roles = array_map(static fn (Relator $relator): string => $relator->value.'='.lcfirst($terms->role($relator)), Relator::cases());
        sort($roles);

        self::assertSame(str_replace('dialog,', 'dialogue,', self::MARC), implode(', ', $roles));
        self::assertCount(97, $roles);
    }

    public function testNoTwoRolesShareTheirWords(): void
    {
        foreach ([Terms::english(), Terms::french()] as $terms) {
            $words = array_map($terms->role(...), Relator::cases());

            self::assertSame($words, array_unique($words));
        }
    }

    public function testTheFrenchWords(): void
    {
        $terms = Terms::french();

        self::assertSame('Direction éditoriale', $terms->role(Relator::Editor));
        self::assertSame('Direction éditoriale générale', $terms->role(Relator::EditorialDirector));
        self::assertSame('Tests de jeu', $terms->group(StandardGroup::Playtesting));
        self::assertSame('Vidéo', $terms->part(Part::Video));
        self::assertSame('en partie avec l’IA générative', $terms->generativeAi(GenerativeAi::Partial));
        self::assertSame("\u{00A0}: ", $terms->colon);
    }

    #[DataProvider('locales')]
    public function testTheTermsOfALocale(string $locale, string $language, string $rights): void
    {
        $terms = Terms::forLocale($locale);

        self::assertSame([$language, $rights], [$terms->language, $terms->rightsHeading]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function locales(): iterable
    {
        yield 'en' => ['en', 'en', 'Rights'];
        yield 'en_US' => ['en_US', 'en-US', 'Rights'];
        yield 'fr' => ['fr', 'fr', 'Droits'];
        yield 'fr-CA' => ['fr-CA', 'fr-CA', 'Droits'];
    }

    #[DataProvider('unknownLocales')]
    public function testALocaleWithoutTerms(string $locale, string $written): void
    {
        $this->expectException(MissingTerms::class);
        $this->expectExceptionMessageMatches('/^There are no credits terms for the locale "'.$written.'": build a Terms with its words\.$/D');

        Terms::forLocale($locale);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unknownLocales(): iterable
    {
        yield 'de' => ['de', 'de'];
        yield 'empty' => ['', ''];
        yield 'too long' => [str_repeat('é', 41), '(é){40}'];
    }

    public function testATermIsInvalidWithoutItsLanguage(): void
    {
        $this->expectException(MissingTerms::class);
        $this->expectExceptionMessageMatches('/for the locale "french"/');

        Terms::french('french');
    }

    /**
     * @param Closure(): Terms $build
     */
    #[DataProvider('missing')]
    public function testEveryCaseNeedsWords(Closure $build, string $case): void
    {
        $this->expectException(MissingTerms::class);
        $this->expectExceptionMessageMatches('/^The credits terms in "de" have no words for .*'.$case.'\.$/D');

        $build();
    }

    /**
     * @return iterable<string, array{Closure(): Terms, string}>
     */
    public static function missing(): iterable
    {
        yield 'a part' => [static fn (): Terms => Vocabulary::terms('de', parts: [...Vocabulary::parts(), Part::Code->value => '']), 'Part::Code'];
        yield 'a use of AI' => [static fn (): Terms => Vocabulary::terms('de', generativeAi: []), 'GenerativeAi::'.GenerativeAi::cases()[0]->name];
        yield 'a role' => [static fn (): Terms => Vocabulary::terms('de', roles: ['act' => 'x']), 'Relator::Adapter'];
        yield 'a group' => [static fn (): Terms => Vocabulary::terms('de', groups: ['direction' => 'x']), 'StandardGroup::Design'];
    }

    public function testAnotherLanguage(): void
    {
        self::assertSame('de-AT', Vocabulary::terms('de_at')->language);
    }

    public function testAListInRunningText(): void
    {
        $english = Terms::english();
        $french = Terms::french();

        self::assertSame(['', 'a', 'a and b', 'a, b, and c'], [$english->join([]), $english->join(['a']), $english->join(['a', 'b']), $english->join(['a', 'b', 'c'])]);
        self::assertSame(['a et b', 'a, b et c'], [$french->join(['a', 'b']), $french->join(['a', 'b', 'c'])]);
    }
}
