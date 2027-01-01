<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Event;

use Phil\IdentityProviderBundle\Application\Activity\ActivityKind;

/**
 * What happened to an account. The value is the action written to the audit trail.
 */
enum IdentityEventType: string
{
    case AccountRegistered = 'identity.account.registered';
    case RegistrationForKnownEmail = 'identity.account.registration_for_known_email';
    case EmailVerified = 'identity.account.email_verified';
    case EmailChangeRequested = 'identity.account.email_change_requested';
    case EmailChanged = 'identity.account.email_changed';
    case AccountRenamed = 'identity.account.renamed';
    case AccountErased = 'identity.account.erased';
    case AccountStateChanged = 'identity.account.state_changed';
    case UnprovenMethodsRemoved = 'identity.account.unproven_methods_removed';
    case AddressSet = 'identity.address.set';
    case AddressVerified = 'identity.address.verified';
    case AddressRemoved = 'identity.address.removed';
    case LinksRevoked = 'identity.links.revoked';
    case PasswordChanged = 'identity.password.changed';
    case PasswordResetRequested = 'identity.password.reset_requested';
    case PasswordReset = 'identity.password.reset';
    case SignInFailed = 'identity.sign_in.failed';
    case AccountLocked = 'identity.account.locked';
    case CodeFailed = 'identity.second_factor.failed';
    case CodesLocked = 'identity.second_factor.locked';
    case RiskySignIn = 'identity.sign_in.risky';
    case PasskeyAdded = 'identity.passkey.added';
    case PasskeyRemoved = 'identity.passkey.removed';
    case TotpEnabled = 'identity.totp.enabled';
    case TotpDisabled = 'identity.totp.disabled';
    case RecoveryCodesGenerated = 'identity.recovery_codes.generated';
    case RecoveryCodeUsed = 'identity.recovery_codes.used';
    case PhoneVerified = 'identity.phone.verified';
    case PhoneRemoved = 'identity.phone.removed';
    case LoginLinkSent = 'identity.login_link.sent';
    case SessionOpened = 'identity.session.opened';
    case SessionClosed = 'identity.session.closed';
    case IdentityLinked = 'identity.external.linked';
    case IdentityUnlinked = 'identity.external.unlinked';
    case ConsentGranted = 'identity.consent.granted';
    case ConsentWithdrawn = 'identity.consent.withdrawn';
    case TokensIssued = 'identity.oidc.tokens_issued';
    case TokenReuseDetected = 'identity.oidc.token_reuse';
    case TokenRevoked = 'identity.oidc.token_revoked';
    case ClientRegistered = 'identity.oidc.client_registered';
    case ClientKeysReplaced = 'identity.oidc.client_keys_replaced';
    case SigningKeyRotated = 'identity.oidc.key_rotated';

    /**
     * Where the recent activity page shows the event; `null` for an event it leaves out: those without an account,
     * the routine ones of the provider (tokens issued and revoked by clients) and those that follow from another shown.
     */
    public function activityKind(): ?ActivityKind
    {
        return match ($this) {
            self::SessionOpened, self::SessionClosed, self::SignInFailed, self::AccountLocked, self::RiskySignIn,
            self::CodeFailed, self::CodesLocked,
            self::RecoveryCodeUsed, self::LoginLinkSent, self::TokenReuseDetected => ActivityKind::SignIn,
            self::PasskeyAdded, self::PasskeyRemoved, self::TotpEnabled, self::TotpDisabled, self::PhoneVerified,
            self::PhoneRemoved, self::IdentityLinked, self::IdentityUnlinked => ActivityKind::Device,
            self::AccountRegistered, self::RegistrationForKnownEmail, self::EmailChangeRequested, self::EmailChanged,
            self::AccountRenamed, self::AccountStateChanged, self::AddressSet, self::AddressRemoved, self::LinksRevoked, self::PasswordChanged,
            self::PasswordResetRequested, self::PasswordReset, self::RecoveryCodesGenerated, self::ConsentGranted,
            self::ConsentWithdrawn, self::UnprovenMethodsRemoved => ActivityKind::Change,
            self::EmailVerified, self::AddressVerified, self::AccountErased, self::TokensIssued, self::TokenRevoked,
            self::ClientRegistered, self::ClientKeysReplaced, self::SigningKeyRotated => null,
        };
    }
}
