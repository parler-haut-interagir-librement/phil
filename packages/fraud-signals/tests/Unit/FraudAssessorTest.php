<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Generator;
use Phil\FraudSignals\Assessment;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Decision;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Signal\ListedIp;
use Phil\FraudSignals\SubjectKind;
use Phil\FraudSignals\Submission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FraudAssessor::class)]
#[CoversClass(Assessment::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Policy::class)]
final class FraudAssessorTest extends TestCase
{
    public function testTheWeightsAddUpToADecision(): void
    {
        $assessor = new FraudAssessor($this->signals(), Policy::of(review: 30, hold: 70));

        $accepted = $assessor->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'CA', cardAttempts: 1));
        self::assertSame(SubjectKind::Order, $accepted->kind);
        self::assertSame(Decision::Accept, $accepted->decision);
        self::assertSame(Decision::Accept, $accepted->wouldBe);
        self::assertSame(0, $accepted->score);
        self::assertSame([], $accepted->findings);

        $reviewed = $assessor->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR'));
        self::assertSame(Decision::Review, $reviewed->decision);
        self::assertSame(30, $reviewed->score);
        self::assertSame(30, $reviewed->observedScore);
        self::assertSame(['country.billing-shipping'], $reviewed->signals());

        $held = $assessor->assess(Submission::order(ip: '198.51.100.7', billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 4));
        self::assertSame(Decision::Hold, $held->decision);
        self::assertSame(Decision::Hold, $held->wouldBe);
        self::assertSame(80, $held->score);
        self::assertSame(['country.billing-shipping', 'card.attempts', 'ip.tor'], $held->signals());
        self::assertFalse($held->isObserved());
    }

    public function testTheScoreStopsAtOneHundred(): void
    {
        $assessor = new FraudAssessor([
            new CardAttempts(2, 60),
            new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 60),
        ], Policy::of(observing: ['card.attempts']));

        $assessment = $assessor->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 2));

        self::assertSame(60, $assessment->score);
        self::assertSame(100, $assessment->observedScore);

        $all = new FraudAssessor([
            new CardAttempts(2, 60),
            new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 60),
        ], Policy::of())->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 2));

        self::assertSame(100, $all->score);
    }

    public function testObservingEverythingCountsAndWarnsWithoutHolding(): void
    {
        $logger = $this->logger();
        $assessor = new FraudAssessor($this->signals(), Policy::of(observe: true), $logger);

        $assessment = $assessor->assess(Submission::order(ip: '198.51.100.7', billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 4));

        self::assertSame(Decision::Accept, $assessment->decision);
        self::assertSame(Decision::Hold, $assessment->wouldBe);
        self::assertSame(0, $assessment->score);
        self::assertSame(80, $assessment->observedScore);
        self::assertTrue($assessment->isObserved());
        self::assertSame([true, true, true], array_map(static fn (Finding $finding): bool => $finding->observed, $assessment->findings));
        self::assertSame([[
            'warning',
            'Fraud signals observed on a {kind}: {signals} would give {decision}.',
            ['kind' => 'order', 'signals' => 'country.billing-shipping, card.attempts, ip.tor', 'decision' => 'hold', 'applied' => 'accept'],
        ]], $logger->records);
    }

    public function testObservingOneSignalLetsTheOthersDecide(): void
    {
        $logger = $this->logger();
        $assessor = new FraudAssessor($this->signals(), Policy::of(observing: ['ip.tor']), $logger);

        $assessment = $assessor->assess(Submission::signUp(ip: '198.51.100.7'));

        self::assertSame(Decision::Accept, $assessment->decision);
        self::assertSame(Decision::Accept, $assessment->wouldBe);
        self::assertSame(['The IP address is on the list tor. (observed)'], $assessment->reasons());
        self::assertSame([], $logger->records);

        $held = $assessor->assess(Submission::order(ip: '198.51.100.7', billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 4));

        self::assertSame(Decision::Review, $held->decision);
        self::assertSame(Decision::Hold, $held->wouldBe);
        self::assertSame(60, $held->score);
        self::assertSame([[
            'warning',
            'Fraud signals observed on a {kind}: {signals} would give {decision}.',
            ['kind' => 'order', 'signals' => 'ip.tor', 'decision' => 'hold', 'applied' => 'review'],
        ]], $logger->records);
    }

    public function testNoLoggerIsNeeded(): void
    {
        $assessment = new FraudAssessor($this->signals(), Policy::of(observe: true))
            ->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR'));

        self::assertTrue($assessment->isObserved());
    }

    public function testTheSignalsAreChecked(): void
    {
        $named = static fn (string $name): SignalInterface => new readonly class($name) implements SignalInterface {
            public function __construct(private string $name)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function inspect(Submission $submission): ?Finding
            {
                return null;
            }
        };

        new FraudAssessor([$named('a'), $named('b.c-d9'), $named('a'.str_repeat('b', 63))], Policy::of());
        new FraudAssessor(array_map(static fn (int $i): SignalInterface => $named('s'.$i), range(1, 64)), Policy::of());

        $cases = [
            [[$named('Card')], Policy::of(), 'A signal name is 1 to 64 lowercase letters, digits, dots and hyphens, starting with a letter.'],
            [[$named('9a')], Policy::of(), 'A signal name is 1 to 64 lowercase letters, digits, dots and hyphens, starting with a letter.'],
            [[$named('a'.str_repeat('b', 64))], Policy::of(), 'A signal name is 1 to 64 lowercase letters, digits, dots and hyphens, starting with a letter.'],
            [[$named("a\n")], Policy::of(), 'A signal name is 1 to 64 lowercase letters, digits, dots and hyphens, starting with a letter.'],
            [[$named('a'), $named('a')], Policy::of(), 'Two signals are named a.'],
            [array_map(static fn (int $i): SignalInterface => $named('s'.$i), range(1, 65)), Policy::of(), 'A service holds 64 signals at most.'],
            [[$named('a')], Policy::of(observing: ['a', 'ip.tro']), 'The policy observes ip.tro, which no signal is named.'],
        ];

        foreach ($cases as [$signals, $policy, $message]) {
            try {
                new FraudAssessor($signals, $policy);
                self::fail('The service was built.');
            } catch (InvalidConfiguration $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testSignalsMayComeFromAnyIterable(): void
    {
        $generator = (static function (): Generator {
            yield 'first' => new CardAttempts(2, 50);
            yield 'second' => new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 10);
        })();

        $assessment = new FraudAssessor($generator, Policy::of())->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 2));

        self::assertSame(['card.attempts', 'country.billing-shipping'], $assessment->signals());
        self::assertSame(array_keys($assessment->findings), [0, 1]);
    }

    /**
     * @return list<SignalInterface>
     */
    private function signals(): array
    {
        return [
            new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 30),
            new CardAttempts(3, 30),
            new ListedIp('tor', IpRangeList::fromText('198.51.100.7'), 20),
        ];
    }

    private function logger(): RecordingLogger
    {
        return new RecordingLogger();
    }
}
