<?php

declare(strict_types=1);

namespace Phil\AgeGate\Tests\Unit;

use DateTimeImmutable;
use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDeclarations;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use Phil\AgeGate\InMemoryAgeSignalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AgeDeclarations::class)]
#[CoversClass(InMemoryAgeSignalStore::class)]
#[CoversClass(AssuranceMethod::class)]
#[UsesClass(AgeBracket::class)]
#[UsesClass(AgeBrackets::class)]
#[UsesClass(AgeSignal::class)]
#[UsesClass(InvalidAgeSignal::class)]
final class AgeDeclarationsTest extends TestCase
{
    private InMemoryAgeSignalStore $store;

    private MockClock $clock;

    private AgeDeclarations $declarations;

    protected function setUp(): void
    {
        $this->store = new InMemoryAgeSignalStore();
        $this->clock = new MockClock('2026-12-09 18:30:00 UTC');
        $this->declarations = new AgeDeclarations(AgeBrackets::quebec(), $this->store, $this->clock);
    }

    public function testNothingStandsBeforeTheVisitorAnswers(): void
    {
        self::assertNull($this->declarations->current());
        self::assertNull($this->store->load());
    }

    public function testTheAnswerIsRecordedAsADeclarationOfNow(): void
    {
        $signal = $this->declarations->declare('14-17');

        self::assertSame(['bracket' => '14-17', 'method' => 'self-declaration', 'observedAt' => '2026-12-09T18:30:00Z'], $signal->toArray());
        self::assertSame($signal, $this->declarations->current());
        self::assertSame($signal, $this->store->load());
    }

    public function testAnsweringAgainChangesNothing(): void
    {
        $first = $this->declarations->declare('14-17');
        $this->clock->sleep(60);

        self::assertSame($first, $this->declarations->declare('18+'));
        self::assertSame($first, $this->declarations->current());
    }

    public function testAnAnswerNotOfferedIsRefusedAndRecordsNothing(): void
    {
        try {
            $this->declarations->declare('16+');
            self::fail('An answer not offered was recorded.');
        } catch (InvalidAgeSignal) {
        }

        self::assertNull($this->declarations->current());
    }

    public function testAStrongerSignalReplacesTheDeclaration(): void
    {
        $this->declarations->declare('14-17');
        $verified = new AgeSignal(AgeBracket::between(18, null), AssuranceMethod::Verification, $this->clock->now());

        self::assertSame($verified, $this->declarations->accept($verified));
        self::assertSame($verified, $this->declarations->current());
    }

    public function testASignalAsStrongOrWeakerDoesNotReplaceTheOneThatStands(): void
    {
        $estimated = new AgeSignal(AgeBracket::between(14, 17), AssuranceMethod::Estimation, $this->clock->now());
        $this->declarations->accept($estimated);

        foreach ([AssuranceMethod::Estimation, AssuranceMethod::Inference, AssuranceMethod::SelfDeclaration] as $method) {
            self::assertSame($estimated, $this->declarations->accept(new AgeSignal(AgeBracket::between(18, null), $method, $this->clock->now())));
        }
        self::assertSame($estimated, $this->declarations->declare('18+'));
        self::assertSame($estimated, $this->store->load());
    }

    public function testTheMethodsRankFromTheDeclarationToTheVerification(): void
    {
        $ranked = [AssuranceMethod::SelfDeclaration, AssuranceMethod::Inference, AssuranceMethod::Estimation, AssuranceMethod::Verification];

        foreach ($ranked as $weaker => $method) {
            foreach ($ranked as $other => $compared) {
                self::assertSame($weaker > $other, $method->isStrongerThan($compared), $method->value.' against '.$compared->value);
            }
        }
    }

    public function testTheSignalStandsAtTheMomentItWasGiven(): void
    {
        $this->declarations->declare('18+');
        $this->clock->sleep(3600);

        self::assertEquals(new DateTimeImmutable('2026-12-09 18:30:00 UTC'), $this->declarations->current()?->observedAt);
    }
}
