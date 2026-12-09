<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Symfony;

use Override;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * `PASSKEY_CONFIRMED`, on a `SensitiveAction` subject: granted when the signed-in person confirmed this action, with
 * these parameters, recently enough for its `maxAge`. Denied otherwise, with a request for re-authentication
 * (Symfony 8.2's sudo mode), so that the firewall starts its `re_authentication_entry_point` instead of answering 403.
 *
 * @extends Voter<string, SensitiveAction>
 */
final class PasskeyConfirmationVoter extends Voter
{
    public const string ATTRIBUTE = 'PASSKEY_CONFIRMED';

    public function __construct(
        private readonly StepUp $stepUp,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ATTRIBUTE === $attribute && $subject instanceof SensitiveAction;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUserIdentifier();

        if ('' !== $user && $this->stepUp->isConfirmed($user, $subject)) {
            $vote?->addReason('The person confirmed this action with a passkey recently enough.');

            return true;
        }

        $vote?->addReason('The person must confirm this action with a passkey.');
        $vote?->requestReAuthentication(self::ATTRIBUTE);

        return false;
    }
}
