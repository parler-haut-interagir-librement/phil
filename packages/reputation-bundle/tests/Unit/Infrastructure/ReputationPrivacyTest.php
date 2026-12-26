<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Infrastructure;

use LogicException;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\Reputation\Entry;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Privacy\ReputationPrivacy;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReputationPrivacy::class)]
final class ReputationPrivacyTest extends TestCase
{
    private DbalReputationStore $store;

    private World $world;

    private ReputationPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new DbalReputationStore(World::database());
        $this->world = new World($this->store);
        $this->privacy = new ReputationPrivacy($this->store, $this->world->recognitions);
        $this->world->recognitions->recognize('helpful', 'bob', 'ada', 'answer:1');
        $this->world->recognitions->recognize('helpful', 'cleo', 'bob', 'answer:2');
        $this->world->recognitions->markNotHelpful('bob', 'ada', 'answer:3');
        $this->world->recognitions->correct('ada', 5, 'bob', 'About Ada');
        $this->world->recognitions->correct('bob', -2, 'mod', 'Merged');
    }

    public function testTheExportNamesNobodyElse(): void
    {
        $at = '2026-12-26T12:00:00+00:00';

        self::assertSame('reputation', $this->privacy->module()->value);
        self::assertSame([
            'received' => [
                ['type' => 'recognition', 'kind' => 'helpful', 'subject' => 'answer:2', 'points' => 10, 'annulled' => false, 'reason' => null, 'at' => $at],
                ['type' => 'correction', 'kind' => null, 'subject' => null, 'points' => -2, 'annulled' => false, 'reason' => 'Merged', 'at' => $at],
            ],
            'given' => [
                ['type' => 'recognition', 'kind' => 'helpful', 'subject' => 'answer:1', 'points' => 10, 'annulled' => false, 'at' => $at],
                ['type' => 'not_helpful', 'kind' => null, 'subject' => 'answer:3', 'points' => null, 'annulled' => false, 'at' => $at],
                ['type' => 'correction', 'kind' => null, 'subject' => null, 'points' => 5, 'annulled' => false, 'at' => $at],
            ],
        ], $this->privacy->export(DataSubject::fromString('bob')));
        self::assertSame(['given'], array_keys($this->privacy->export(DataSubject::fromString('cleo'))));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('stranger')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('bob@example.org')));
    }

    public function testTheErasureTakesBackWhatWasGivenAndASecondOneChangesNothing(): void
    {
        self::assertSame(16, $this->world->standings->of('ada')->points);
        $expected = ErasureReport::of('reputation', ['phil_reputation_entry' => ErasureEffect::Deleted, 'phil_reputation_entry.given_by' => ErasureEffect::Redacted]);
        $left = [];

        foreach ([1, 2] as $pass) {
            self::assertEquals($expected, $this->privacy->erase(DataSubject::fromString('bob')));
            $left[$pass] = $this->store->entriesOf('ada');
            self::assertSame(6, $this->world->standings->of('ada')->points);
            self::assertSame([], $this->privacy->export(DataSubject::fromString('bob')));
        }

        self::assertSame(['[erased]'], array_map(static fn (Entry $entry): string => $entry->by, $left[1]));
        self::assertEquals($left[1], $left[2]);
        self::assertEquals($expected, $this->privacy->erase(DataSubject::fromString('bob@example.org')));
    }

    /**
     * The ledger is forgotten already when the listeners hear of it.
     */
    public function testAListenerInErrorLeavesNothingOfTheAccount(): void
    {
        $this->world->dispatcher->listener = static function (): never {
            throw new LogicException('Down');
        };

        try {
            $this->privacy->erase(DataSubject::fromString('bob'));
            self::fail('The error is not hidden.');
        } catch (LogicException) {
            self::assertSame([], $this->store->givenBy('bob'));
            self::assertSame([], $this->store->entriesOf('bob'));
        }
    }
}
