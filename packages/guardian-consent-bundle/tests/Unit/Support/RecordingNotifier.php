<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Closure;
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

    /** @var (Closure(MemberId): bool)|null what sending a handover notice does before it leaves; false when it does not */
    public ?Closure $onHandover = null;

    #[Override]
    public function sendConfirmation(ConsentRequest $request, ConfirmationToken $token): void
    {
        $this->tokens[] = $token->toString();
    }

    #[Override]
    public function sendHandoverNotice(MemberId $member): bool
    {
        if ($this->onHandover instanceof Closure && !($this->onHandover)($member)) {
            return false;
        }

        $this->handovers[] = $member->value;

        return true;
    }

    public function lastToken(): string
    {
        return [] === $this->tokens ? '' : $this->tokens[\count($this->tokens) - 1];
    }
}
