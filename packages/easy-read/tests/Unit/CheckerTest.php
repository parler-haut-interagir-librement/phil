<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use Phil\EasyRead\Checker;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;
use Phil\EasyRead\Report;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Tests\Unit\Fixture\CountingRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Checker::class)]
#[CoversClass(Report::class)]
final class CheckerTest extends TestCase
{
    public function testTheDefaultRulesRunInOrder(): void
    {
        self::assertSame(['sentence-length', 'paragraph-length', 'long-words', 'capitals', 'numbers-as-words', 'special-characters'], new Checker()->ruleIds());
    }

    public function testATextIsCheckedRuleByRule(): void
    {
        $text = "La demande est traitée par le ministère dans un délai de trente jours ouvrables suivant la réception de l'ensemble des documents justificatifs.\n\nLa CNESST vous écrit; merci.";
        $report = new Checker()->check($text, Level::EasyRead, 'fr-CA');

        self::assertSame(['sentence-length', 'long-words', 'capitals', 'numbers-as-words', 'special-characters'], $report->rules());
        self::assertFalse($report->isClean());
        self::assertSame(Level::EasyRead, $report->level);
        self::assertSame('fr-CA', $report->locale);
        self::assertSame(2, $report->paragraphs);
        self::assertSame(2, $report->sentences);
        self::assertSame(27, $report->words);
        self::assertFalse($report->truncated);
        self::assertSame(13.5, $report->meanSentenceLength());
        self::assertSame(['justificatifs'], array_map(static fn (Finding $finding): string => $finding->excerpt, $report->findingsOf('long-words')));
        self::assertSame([], $report->findingsOf('paragraph-length'));
        self::assertSame(['capitals'], new Checker()->check($text, Level::PlainLanguage, 'fr')->rules());
    }

    public function testAPlainTextIsClean(): void
    {
        $report = new Checker()->check("Vous recevez une lettre.\nLisez-la.", Level::EasyRead, 'fr');

        self::assertTrue($report->isClean());
        self::assertSame([], $report->rules());
        self::assertSame(2.5, $report->meanSentenceLength());
    }

    public function testTheMeanIsRoundedToOneDecimal(): void
    {
        self::assertSame(1.3, new Checker()->check("Un.\nDeux mots.\nUn.", Level::PlainLanguage, 'fr')->meanSentenceLength());
        self::assertSame(1.7, new Checker()->check("Un.\nDeux mots.\nDeux mots.", Level::PlainLanguage, 'fr')->meanSentenceLength());
        self::assertSame(0.0, new Report(Level::PlainLanguage, 'fr', [], 0, 0, 0)->meanSentenceLength());
    }

    public function testAReportGivesItsValues(): void
    {
        $report = new Checker()->check('Lisez la lettre de la CNESST.', Level::PlainLanguage, 'fr');

        self::assertSame([
            'level' => 'plain-language',
            'locale' => 'fr',
            'paragraphs' => 1,
            'sentences' => 1,
            'words' => 6,
            'mean_sentence_length' => 6.0,
            'truncated' => false,
            'findings' => [['rule' => 'capitals', 'paragraph' => 1, 'sentence' => 1, 'excerpt' => 'CNESST', 'measure' => null, 'limit' => null]],
        ], $report->toArray());
    }

    public function testTheRulesSeeTheLanguageOfTheLocale(): void
    {
        $checker = new Checker([new PassiveVoice()]);

        self::assertSame(['passive-voice'], $checker->check('The form is sent.', Level::PlainLanguage, 'en-CA')->rules());
        self::assertSame([], $checker->check('The form is sent.', Level::PlainLanguage, 'fr-CA')->rules());
    }

    public function testThePassiveVoiceIsLeftOutOfTheDefaultRules(): void
    {
        self::assertSame([], new Checker()->check('Il est parti. The form is sent.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame([], new Checker()->check('The form is sent.', Level::PlainLanguage, 'en')->rules());
    }

    public function testAReportKeepsAThousandFindings(): void
    {
        $text = implode("\n", array_fill(0, 1001, 'La CNESST.'));
        $report = new Checker([new SentenceLength(), $this->everySentence()])->check($text, Level::PlainLanguage, 'fr');

        self::assertCount(1000, $report->findings);
        self::assertTrue($report->truncated);

        $exact = new Checker([$this->everySentence()])->check(implode("\n", array_fill(0, 1000, 'Un.')), Level::PlainLanguage, 'fr');

        self::assertCount(1000, $exact->findings);
        self::assertFalse($exact->truncated);
    }

    public function testTheRulesStopBeingReadAtTheBound(): void
    {
        $first = new CountingRule('first', 2000);
        $second = new CountingRule('second', 10);
        $report = new Checker([$first, $second])->check('Un.', Level::PlainLanguage, 'fr');

        self::assertCount(1000, $report->findings);
        self::assertTrue($report->truncated);
        self::assertSame(1001, $first->pulled);
        self::assertSame(0, $second->pulled);
    }

    public function testEachRuleIsNamedOnceAmongItsFindings(): void
    {
        $report = new Checker()->check("Anticonstitutionnellement et intergouvernementalisme.\nLa CNESST.", Level::PlainLanguage, 'fr');

        self::assertSame(['long-words', 'long-words', 'capitals'], array_map(static fn (Finding $finding): string => $finding->rule, $report->findings));
        self::assertSame(['long-words', 'capitals'], $report->rules());
        self::assertFalse(new Report(Level::PlainLanguage, 'fr', [], 0, 0, 0)->truncated);
    }

    public function testAnApplicationPassesItsOwnRules(): void
    {
        $checker = new Checker([$this->everySentence()]);

        self::assertSame(['every-sentence'], $checker->ruleIds());
        self::assertSame(['every-sentence'], $checker->check('Un.', Level::PlainLanguage, 'fr')->rules());
        self::assertSame([], new Checker([])->ruleIds());
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidRuleIds(): iterable
    {
        yield 'empty' => [['']];
        yield 'uppercase' => [['Rule']];
        yield 'leading digit' => [['1rule']];
        yield 'too long' => [['a'.str_repeat('b', 40)]];
        yield 'trailing line break' => [["rule\n"]];
        yield 'twice' => [['rule', 'rule']];
    }

    /**
     * @param list<string> $ids
     */
    #[DataProvider('invalidRuleIds')]
    public function testARuleIdentifierIsBoundedAndUnique(array $ids): void
    {
        $this->expectExceptionObject(InvalidVersion::because('The identifier of a rule is 1 to 40 lowercase letters, digits or "-", starting with a letter, and unique among the rules.'));

        new Checker(array_map($this->named(...), $ids));
    }

    public function testARuleIdentifierOfFortyCharactersIsKept(): void
    {
        $id = 'a'.str_repeat('b-9', 13);

        self::assertSame([$id, 'b'], new Checker([$this->named($id), $this->named('b')])->ruleIds());
    }

    public function testAnInvalidTextIsRefused(): void
    {
        $this->expectException(InvalidVersion::class);

        new Checker()->check('', Level::PlainLanguage, 'fr');
    }

    public function testAnInvalidLocaleIsRefused(): void
    {
        $this->expectException(InvalidVersion::class);

        new Checker()->check('Un.', Level::PlainLanguage, 'FR');
    }

    private function everySentence(): RuleInterface
    {
        return new class implements RuleInterface {
            public function id(): string
            {
                return 'every-sentence';
            }

            public function check(Document $document, Level $level, string $language): iterable
            {
                foreach ($document->sentences() as [$p, $s, $sentence]) {
                    yield new Finding('every-sentence', $p, $s, $sentence->text);
                }
            }
        };
    }

    private function named(string $id): RuleInterface
    {
        return new readonly class($id) implements RuleInterface {
            public function __construct(
                private string $id,
            ) {
            }

            public function id(): string
            {
                return $this->id;
            }

            public function check(Document $document, Level $level, string $language): iterable
            {
                return [];
            }
        };
    }
}
