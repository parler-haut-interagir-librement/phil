<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Override;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\MemberId;

/**
 * Keeps the tokens it would have mailed, the latest last.
 */
final class RecordingNotifier implements Notifier
{
    /** @var list<string> */
    public array $tokens = [];

    /** @var list<string> */
    public array $handovers = [];

    #[Override]
    public function sendConfirmation(ConsentRequest $request, ConfirmationToken $token): void
    {
        $this->tokens[] = $token->toString();
    }

    #[Override]
    public function sendHandoverNotice(MemberId $member): void
    {
        $this->handovers[] = $member->value;
    }

    public function lastToken(): string
    {
        return [] === $this->tokens ? '' : $this->tokens[\count($this->tokens) - 1];
    }
}
