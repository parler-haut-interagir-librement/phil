<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * Tells every device that holds a pass that it changed, and forgets those Apple no longer knows. Record the change in
 * the registry first: the phone asks for the pass as soon as it is told.
 */
final readonly class UpdateNotifier
{
    public function __construct(
        private PassRegistry $registry,
        private PushSender $sender,
    ) {
    }

    public function notify(string $passType, string $serial): NotifiedDevices
    {
        $accepted = 0;
        $forgotten = 0;
        $refused = 0;
        $toRetry = [];

        foreach ($this->registry->pushTokens($passType, $serial) as $pushToken) {
            switch ($this->sender->send($pushToken)) {
                case PushOutcome::Accepted:
                    ++$accepted;

                    break;
                case PushOutcome::Gone:
                    $this->registry->forgetPushToken($pushToken);
                    ++$forgotten;

                    break;
                case PushOutcome::Refused:
                    ++$refused;

                    break;
                case PushOutcome::Retry:
                    $toRetry[] = $pushToken;

                    break;
            }
        }

        return new NotifiedDevices($accepted, $forgotten, $refused, $toRetry);
    }
}
