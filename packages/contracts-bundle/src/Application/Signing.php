<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Application;

use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\Signer;

/**
 * What a signing link opens: the contract, its document to show, and who is asked to sign it. The page sends back
 * `Contract::$documentHash` with the signature, which names the document the signer was shown.
 */
final readonly class Signing
{
    public function __construct(
        public Contract $contract,
        public Signer $signer,
    ) {
    }
}
