<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Functional\App;

use Phil\ContractsBundle\Domain\Event\ContractCompleted;
use Phil\ContractsBundle\Domain\Event\SignatureRequested;

/**
 * What the application's listener would mail: the link of each signer, by role, and the contracts in force.
 */
final class RecordingListener
{
    /** @var array<string, string> */
    public array $tokens = [];

    /** @var list<string> */
    public array $completed = [];

    public function onRequested(SignatureRequested $requested): void
    {
        $this->tokens[$requested->role] = $requested->token;
    }

    public function onCompleted(ContractCompleted $completed): void
    {
        $this->completed[] = $completed->contractId;
    }
}
