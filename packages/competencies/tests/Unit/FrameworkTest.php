<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use Phil\Competencies\AggregationRule;
use Phil\Competencies\Association;
use Phil\Competencies\AssociationType;
use Phil\Competencies\Competency;
use Phil\Competencies\Exception\InvalidFramework;
use Phil\Competencies\Exception\UnknownCompetency;
use Phil\Competencies\Framework;
use Phil\Competencies\Origin;
use Phil\Competencies\Scale;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Framework::class)]
#[CoversClass(Competency::class)]
#[CoversClass(Association::class)]
#[CoversClass(InvalidFramework::class)]
#[CoversClass(UnknownCompetency::class)]
final class FrameworkTest extends TestCase
{
    /**
     * @param list<Competency>  $competencies
     * @param list<Association> $associations
     */
    private function framework(array $competencies, array $associations = []): Framework
    {
        return new Framework('fw', 'Digital skills', Scale::binary(), $competencies, $associations);
    }

    /**
     * Children listed before their parents, siblings in a given order.
     */
    private function sample(): Framework
    {
        return $this->framework([
            new Competency('1.2', 'Search', '1'),
            new Competency('1.1', 'Browse', '1'),
            new Competency('2', 'Communication'),
            new Competency('1.1.1', 'Use tabs', '1.1'),
            new Competency('1', 'Information'),
            new Competency('2.1', 'Email', '2'),
        ], [
            new Association('1.1', AssociationType::Precedes, '1.2'),
            new Association('2.1', AssociationType::IsRelatedTo, '1.2'),
        ]);
    }

    /**
     * @param list<Competency> $competencies
     *
     * @return list<string>
     */
    private function ids(array $competencies): array
    {
        return array_map(static fn (Competency $competency): string => $competency->id, $competencies);
    }

    public function testTheTreeIsReadParentsFirstSiblingsInTheirOrder(): void
    {
        $framework = $this->sample();

        self::assertCount(6, $framework);
        self::assertSame(['2', '1'], $this->ids($framework->roots()));
        self::assertSame(['2', '2.1', '1', '1.2', '1.1', '1.1.1'], $this->ids($framework->competencies()));
        self::assertSame(['1.2', '1.1'], $this->ids($framework->children('1')));
        self::assertSame([], $framework->children('1.1.1'));
        self::assertSame('1.1', $framework->parent('1.1.1')?->id);
        self::assertNull($framework->parent('1'));
        self::assertSame(['1.1', '1'], $this->ids($framework->ancestors('1.1.1')));
        self::assertSame([], $framework->ancestors('2'));
        self::assertSame(0, $framework->depth('1'));
        self::assertSame(1, $framework->depth('1.2'));
        self::assertSame(2, $framework->depth('1.1.1'));
        self::assertTrue($framework->has('2.1'));
        self::assertFalse($framework->has('3'));
        self::assertSame('Email', $framework->get('2.1')->name);
    }

    public function testTheFrameworkKeepsWhatItIsGiven(): void
    {
        $uri = Url::fromString('https://frameworks.example/digital');
        $framework = new Framework('fw', 'Digital skills', Scale::binary(), [], [], '2.0', $uri, Origin::Case);

        self::assertSame('fw', $framework->id);
        self::assertSame('Digital skills', $framework->title);
        self::assertSame('binary', $framework->scale->id);
        self::assertSame('2.0', $framework->version);
        self::assertSame($uri, $framework->uri);
        self::assertSame(Origin::Case, $framework->origin);
        self::assertCount(0, $framework);
        self::assertSame([], $framework->roots());

        $default = $this->framework([]);
        self::assertSame('', $default->version);
        self::assertNull($default->uri);
        self::assertSame(Origin::Local, $default->origin);
    }

    public function testAssociationsAreFoundFromEitherEnd(): void
    {
        $framework = $this->sample();

        self::assertCount(2, $framework->associations);
        self::assertCount(2, $framework->associationsOf('1.2'));
        self::assertSame(AssociationType::IsRelatedTo, $framework->associationsOf('1.2', AssociationType::IsRelatedTo)[0]->type);
        self::assertSame('2.1', $framework->associationsOf('1.2', AssociationType::IsRelatedTo)[0]->originId);
        self::assertCount(1, $framework->associationsOf('1.1'));
        self::assertSame('1.2', $framework->associationsOf('1.1', AssociationType::Precedes)[0]->destinationId);
        self::assertSame([], $framework->associationsOf('1.1', AssociationType::ExactMatchOf));
        self::assertSame([], $framework->associationsOf('2'));
    }

    public function testAnUnknownCompetencyIsRefusedByEveryReader(): void
    {
        $framework = $this->sample();

        foreach ([
            static fn (): Competency => $framework->get('9'),
            static fn (): array => $framework->children('9'),
            static fn (): ?Competency => $framework->parent('9'),
            static fn (): int => $framework->depth('9'),
            static fn (): array => $framework->associationsOf('9'),
        ] as $read) {
            try {
                $read();
                self::fail('An unknown competency is read.');
            } catch (UnknownCompetency $unknownCompetency) {
                self::assertSame('The framework "fw" holds no competency "9".', $unknownCompetency->getMessage());
            }
        }
    }

    public function testACompetencyKeepsWhatItIsGiven(): void
    {
        $uri = Url::fromString('https://frameworks.example/c/1');
        $competency = new Competency('1', 'Information', null, '1', 'Find information.', $uri, AggregationRule::manual());

        self::assertSame('1', $competency->code);
        self::assertSame('Find information.', $competency->description);
        self::assertSame($uri, $competency->uri);
        self::assertSame('manual', $competency->rule->toString());
        self::assertSame('all', new Competency('2', 'Other')->rule->toString());
        self::assertNull(new Competency('2', 'Other')->parentId);
    }

    public function testADuplicateIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('The competency framework is refused: it holds the competency "1" twice.');

        $this->framework([new Competency('1', 'A'), new Competency('1', 'B')]);
    }

    public function testAMissingParentIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the parent "9" of the competency "1.1" is not in the framework');

        $this->framework([new Competency('1', 'A'), new Competency('1.1', 'B', '9')]);
    }

    public function testACycleIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the competency "a" is its own ancestor');

        $this->framework([new Competency('r', 'Root'), new Competency('a', 'A', 'b'), new Competency('b', 'B', 'a')]);
    }

    public function testACompetencyItsOwnParentIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the competency "a" is its own ancestor');

        $this->framework([new Competency('a', 'A', 'a')]);
    }

    public function testThirtyTwoLevelsAreAcceptedAndNotMore(): void
    {
        $chain = [new Competency('c0', 'Level 0')];

        for ($i = 1; $i < 32; ++$i) {
            $chain[] = new Competency('c'.$i, 'Level '.$i, 'c'.($i - 1));
        }

        self::assertSame(31, $this->framework($chain)->depth('c31'));

        $chain[] = new Competency('c32', 'Level 32', 'c31');

        $this->expectExceptionMessageIsOrContains('the competency "c32" is deeper than 32 levels');

        $this->framework($chain);
    }

    public function testTheNumberOfCompetenciesIsBounded(): void
    {
        $competencies = [];

        for ($i = 0; $i < 10_000; ++$i) {
            $competencies[] = new Competency('c'.$i, 'C');
        }

        self::assertCount(10_000, $this->framework($competencies));

        $competencies[] = new Competency('extra', 'C');

        $this->expectExceptionMessageIsOrContains('it holds 10001 competencies; a framework holds at most 10000');

        $this->framework($competencies);
    }

    public function testFiftyThousandAssociationsAreAccepted(): void
    {
        $competencies = [];

        for ($i = 0; $i < 300; ++$i) {
            $competencies[] = new Competency('c'.$i, 'C');
        }

        $associations = [];

        for ($from = 0; $from < 300 && \count($associations) < 50_000; ++$from) {
            for ($to = 0; $to < 300 && \count($associations) < 50_000; ++$to) {
                if ($from !== $to) {
                    $associations[] = new Association('c'.$from, AssociationType::Precedes, 'c'.$to);
                }
            }
        }

        self::assertCount(50_000, $this->framework($competencies, $associations)->associations);
    }

    public function testAnAssociationKeyKeepsItsThreePartsApart(): void
    {
        self::assertSame("a\nprecedes\nb", new Association('a', AssociationType::Precedes, 'b')->key());
        self::assertNotSame(new Association('ab', AssociationType::Precedes, 'c')->key(), new Association('a', AssociationType::Precedes, 'bc')->key());
    }

    public function testTheNumberOfAssociationsIsBounded(): void
    {
        $association = new Association('a', AssociationType::IsRelatedTo, 'b');

        $this->expectExceptionMessageIsOrContains('it holds 50001 associations; a framework holds at most 50000');

        $this->framework([new Competency('a', 'A'), new Competency('b', 'B')], array_fill(0, 50_001, $association));
    }

    public function testAnAtLeastRuleNeedsEnoughChildren(): void
    {
        $framework = $this->framework([
            new Competency('p', 'Parent', rule: AggregationRule::atLeast(2)),
            new Competency('a', 'A', 'p'),
            new Competency('b', 'B', 'p'),
        ]);

        self::assertSame(2, $framework->get('p')->rule->count);

        $this->expectExceptionMessageIsOrContains('the competency "p" asks for 3 proficient children and has 2');

        $this->framework([
            new Competency('p', 'Parent', rule: AggregationRule::atLeast(3)),
            new Competency('a', 'A', 'p'),
            new Competency('b', 'B', 'p'),
        ]);
    }

    public function testAnAtLeastRuleOnALeafIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the competency "leaf" asks for 1 proficient children and has 0');

        $this->framework([new Competency('leaf', 'Leaf', rule: AggregationRule::atLeast(1))]);
    }

    public function testAnAssociationToAnUnknownCompetencyIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the association "a" "precedes" "z" names a competency that is not in the framework');

        $this->framework([new Competency('a', 'A')], [new Association('a', AssociationType::Precedes, 'z')]);
    }

    public function testAnAssociationFromAnUnknownCompetencyIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the association "z" "precedes" "a" names a competency that is not in the framework');

        $this->framework([new Competency('a', 'A')], [new Association('z', AssociationType::Precedes, 'a')]);
    }

    public function testARepeatedAssociationIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('it holds the association "a" "isPeerOf" "b" twice');

        $this->framework([new Competency('a', 'A'), new Competency('b', 'B')], [
            new Association('a', AssociationType::IsPeerOf, 'b'),
            new Association('a', AssociationType::IsPeerOf, 'b'),
        ]);
    }

    public function testTheSameEndsWithAnotherTypeAreAnotherAssociation(): void
    {
        $framework = $this->framework([new Competency('a', 'A'), new Competency('b', 'B')], [
            new Association('a', AssociationType::IsPeerOf, 'b'),
            new Association('a', AssociationType::Precedes, 'b'),
            new Association('b', AssociationType::IsPeerOf, 'a'),
        ]);

        self::assertCount(3, $framework->associations);
    }

    public function testAnAssociationWithItselfIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the competency "a" is associated with itself');

        new Association('a', AssociationType::IsRelatedTo, 'a');
    }

    public function testAnAssociationWithABadEndIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the destination of an association is empty');

        new Association('a', AssociationType::IsRelatedTo, '');
    }

    public function testAnAssociationWithABadOriginIsRefused(): void
    {
        $this->expectExceptionMessageIsOrContains('the origin of an association holds a control character');

        new Association("a\x00", AssociationType::IsRelatedTo, 'b');
    }

    public function testTheFrameworkFieldsAreChecked(): void
    {
        foreach ([
            'its identifier is empty' => static fn (): Framework => new Framework(' ', 'T', Scale::binary(), []),
            'its title is empty' => static fn (): Framework => new Framework('fw', '', Scale::binary(), []),
            'its title is longer than 1000 bytes' => static fn (): Framework => new Framework('fw', str_repeat('t', 1001), Scale::binary(), []),
            'its version is longer than 64 bytes' => static fn (): Framework => new Framework('fw', 'T', Scale::binary(), [], [], str_repeat('v', 65)),
        ] as $problem => $build) {
            try {
                $build();
                self::fail('The framework is accepted.');
            } catch (InvalidFramework $invalidFramework) {
                self::assertSame('The competency framework is refused: '.$problem.'.', $invalidFramework->getMessage());
            }
        }

        self::assertSame(64, \strlen(new Framework('fw', str_repeat('t', 1000), Scale::binary(), [], [], str_repeat('v', 64))->version));
    }

    public function testTheCompetencyFieldsAreChecked(): void
    {
        foreach ([
            'the identifier of a competency is empty' => static fn (): Competency => new Competency('', 'N'),
            'in the competency "c", the identifier of its parent is empty' => static fn (): Competency => new Competency('c', 'N', ''),
            'in the competency "c", the name is empty' => static fn (): Competency => new Competency('c', ' '),
            'in the competency "c", the name is longer than 4000 bytes' => static fn (): Competency => new Competency('c', str_repeat('n', 4001)),
            'in the competency "c", the code is longer than 64 bytes' => static fn (): Competency => new Competency('c', 'N', null, str_repeat('1', 65)),
            'in the competency "c", the code holds a control character' => static fn (): Competency => new Competency('c', 'N', null, "1\x01"),
            'in the competency "c", the description is longer than 20000 bytes' => static fn (): Competency => new Competency('c', 'N', null, '', str_repeat('d', 20_001)),
        ] as $problem => $build) {
            try {
                $build();
                self::fail('The competency is accepted.');
            } catch (InvalidFramework $invalidFramework) {
                self::assertSame('The competency framework is refused: '.$problem.'.', $invalidFramework->getMessage());
            }
        }

        $longest = new Competency('c', str_repeat('n', 4000), 'p', str_repeat('1', 64), str_repeat('d', 20_000));
        self::assertSame(20_000, \strlen($longest->description));
        self::assertSame('', new Competency('c', 'N', null, '', '')->code);
    }
}
