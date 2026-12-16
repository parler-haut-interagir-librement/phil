<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Psr\Log\LoggerInterface;

/**
 * Assesses an order or a sign-up: every signal reads the submission, the weights of what they find add up to a score,
 * and the policy turns the score into a decision, with its reasons.
 *
 * When observation spares a submission — the policy observes, or one of the signals that found something is observed —
 * a warning is logged naming the kind of submission, the signals and the decision full enforcement would give, never a
 * fact of the submission.
 */
final readonly class FraudAssessor
{
    public const int MAX_SIGNALS = 64;

    /** @var list<SignalInterface> */
    private array $signals;

    /**
     * @param iterable<SignalInterface> $signals
     *
     * @throws InvalidConfiguration when a signal name is malformed or repeated, or the policy observes an unknown signal
     */
    public function __construct(iterable $signals, private Policy $policy, private ?LoggerInterface $logger = null)
    {
        $byName = [];
        $list = [];

        foreach ($signals as $signal) {
            $name = $signal->name();

            if (1 !== preg_match('/^[a-z][a-z0-9.-]{0,63}$/D', $name)) {
                throw new InvalidConfiguration('A signal name is 1 to 64 lowercase letters, digits, dots and hyphens, starting with a letter.');
            }

            if (isset($byName[$name])) {
                throw new InvalidConfiguration(\sprintf('Two signals are named %s.', $name));
            }

            $byName[$name] = $name;
            $list[] = $signal;
        }

        if (\count($byName) > self::MAX_SIGNALS) {
            throw new InvalidConfiguration(\sprintf('A service holds %d signals at most.', self::MAX_SIGNALS));
        }

        foreach ($policy->observing as $observed) {
            if (!isset($byName[$observed])) {
                throw new InvalidConfiguration(\sprintf('The policy observes %s, which no signal is named.', $observed));
            }
        }

        $this->signals = $list;
    }

    public function assess(Submission $submission): Assessment
    {
        $findings = [];
        $score = 0;
        $observedScore = 0;
        $observedSignals = [];

        foreach ($this->signals as $signal) {
            $finding = $signal->inspect($submission);

            if (null === $finding) {
                continue;
            }

            $observedScore += $finding->weight;

            if ($this->policy->observes($finding->signal)) {
                $finding = $finding->asObserved();
                $observedSignals[] = $finding->signal;
            } else {
                $score += $finding->weight;
            }

            $findings[] = $finding;
        }

        $score = min(100, $score);
        $observedScore = min(100, $observedScore);
        $wouldBe = $this->policy->decisionFor($observedScore);
        $decision = $this->policy->observe ? Decision::Accept : $this->policy->decisionFor($score);

        if ($wouldBe !== $decision) {
            $this->logger?->warning('Fraud signals observed on a {kind}: {signals} would give {decision}.', [
                'kind' => $submission->kind->value,
                'signals' => implode(', ', $observedSignals),
                'decision' => $wouldBe->value,
                'applied' => $decision->value,
            ]);
        }

        return new Assessment($submission->kind, $decision, $wouldBe, $score, $observedScore, $findings);
    }
}
