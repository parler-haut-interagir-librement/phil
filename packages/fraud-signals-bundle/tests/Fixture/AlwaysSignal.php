<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Fixture;

use Override;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Submission;

/**
 * A signal of the application's own, which finds something in every submission.
 */
final readonly class AlwaysSignal implements SignalInterface
{
    #[Override]
    public function name(): string
    {
        return 'app.always';
    }

    #[Override]
    public function inspect(Submission $submission): Finding
    {
        return new Finding('app.always', 'app.always', 'Always.', [], 10);
    }
}
