<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Contract;

use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;

/**
 * One signal of fraud: it reads a submission and says, in words, why it counts, or finds nothing.
 *
 * A signal keeps nothing between two calls but what it counts in its store: one instance serves every request of a
 * worker.
 */
interface SignalInterface
{
    /**
     * The stable name of the signal, unique among the signals of a service: lowercase letters, digits, dots and
     * hyphens, 64 characters at most, such as `country.billing-shipping`. A policy names it to observe it.
     */
    public function name(): string;

    /**
     * What the signal finds in the submission, or null when nothing points to fraud or its facts are missing. A signal
     * may count the submission as it reads it, as the velocity signals do: two calls are two submissions.
     */
    public function inspect(Submission $submission): ?Finding;
}
