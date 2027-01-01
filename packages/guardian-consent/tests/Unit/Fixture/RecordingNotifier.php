<?php

declare(strict_types=1);

namespace Phil\GuardianConsent\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Contract\Notifier;
use Phil\GuardianConsent\MemberId;

/**
 * A notifier that keeps what it sends. The handover notice may be made to fail, or to say the member has no address.
 */
final class RecordingNotifier implements Notifier
{
    /** @var list<array{ConsentRequest, ConfirmationToken}> */
    public array $confirmations = [];

    /** @var list<string> */
    public array $handoverNotices = [];

    /** @var (Closure(MemberId): bool)|null what sending a handover notice does before it leaves; false when it does not */
    public ?Closure $onHandover = null;

    #[Override]
    public function sendConfirmation(ConsentRequest $request, ConfirmationToken $token): void
    {
        $this->confirmations[] = [$request, $token];
    }

    #[Override]
    public function sendHandoverNotice(MemberId $member): bool
    {
        if ($this->onHandover instanceof Closure && !($this->onHandover)($member)) {
            return false;
        }

        $this->handoverNotices[] = $member->value;

        return true;
    }

    /**
     * The text of the last token sent.
     */
    public function lastToken(): string
    {
        $last = end($this->confirmations);

        return false === $last ? '' : $last[1]->toString();
    }
}
