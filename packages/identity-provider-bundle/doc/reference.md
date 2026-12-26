# Reference

## Public types

| Type | Role |
|---|---|
| `PhilIdentityProviderBundle` | The bundle: its configuration `phil_identity_provider`, its Doctrine mappings and its services. |
| `Application\Accounts` | Registration, addresses, names, passwords, failed sign-ins, states. |
| `Application\AccountAddresses` | The recovery and notice addresses of an account. |
| `Application\AccountErasure` | The export and the erasure of what the bundle holds of an account. |
| `Infrastructure\Privacy\IdentityPrivacy` | That export and erasure, given to `phil/privacy-bundle` when it is installed. |
| `Application\EmailCanonicalizer` | The canonical form of an address, its subaddress left out on demand. |
| `Application\Identifier\UlidAccountIdGenerator`, `UuidV7AccountIdGenerator` | The identifiers of new accounts: ULID or UUIDv7. |
| `Application\AccountLinks`, `Application\SignedLinks` | The links that verify an address, confirm a change of address and reset a password, signed or stored. |
| `Application\SignInMethods` | The passkeys, second factors, linked identities, other addresses and consents of an account, counted, or removed together. |
| `Application\CodeAttempts` | The wrong codes of the second step, counted on the account, and the wait they lead to. |
| `Application\Oidc\GrantRevocation` | Revokes the codes and tokens an account granted, to one client or to all, by whole families. |
| `Application\PasswordRules` | What a new password must be. |
| `Application\Passkeys` | The WebAuthn ceremonies and the list of passkeys. |
| `Application\SecondFactors` | The authenticator application and the recovery codes. |
| `Application\PhoneVerification` | The verification of a phone number. |
| `Application\Sessions` | The signed-in sessions of an account. |
| `Application\Activity\RecentActivity`, `ActivityEntry`, `ActivityKind` | The recent activity of an account, its events and their groups. |
| `Infrastructure\Audit\AuditBundleActivityLog` | The events read back from `phil/audit-bundle`. |
| `Application\ExternalIdentities`, `Application\ExternalIdentity`, `Application\ExternalSignIn` | Federated identities and the accounts they sign in. |
| `Application\Oidc\FileSigningKeys` | The signing keys read from files. |
| `Application\Oidc\Authorization`, `Tokens`, `SigningKeys`, `ClientRegistry`, `ClientAssertions`, `Claims`, `UserClaims`, `LogoutTokens`, `Subjects`, `ProviderSettings` | The OpenID Connect provider. |
| `Application\AccountUser` | The account as Symfony Security sees it. |
| `Application\Modules` | The modules turned on. |
| `Application\Journal`, `Application\Event\IdentityEvent`, `Application\Event\IdentityEventType` | The events, written to the audit trail and dispatched. |
| `Application\Contract\SecretCipher`, `ChallengeStore`, `SmsSender`, `AccountMailer`, `AuditRecorder`, `ActivityLog`, `Transactions`, `LinkOrigin`, `ClaimsProvider`, `Delegations`, `LogoutNotifier`, `AccountIdGenerator`, `AddressCanonicalizer`, `SigningKeySource`, `Signer` | The ports. |
| `Infrastructure\Routing\RouterLinkOrigin` | The links of the emails generated on `public_origin`, and the boot refused in `prod` without it or `framework.trusted_hosts`. |
| `Infrastructure\Security\RegistrationRateLimiter` | The limits of registration and the delay between two verification emails. |
| `Infrastructure\Abuse\AbuseReports` | What the bundle reports to the channel of abuse of phil/rate-limit-bundle, registered when that bundle is installed. |
| `Infrastructure\DependencyInjection\LoginLinkPostOnlyPass` | `check_post_only` set on the `login_link` authenticator of the bundle's check route. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The binary collation of the keys on MySQL and MariaDB. |
| `Infrastructure\Messenger\SendLogoutToken`, `SendLogoutTokenHandler`, `MessengerLogoutNotifier` | The back-channel logout, through Messenger. |
| `Application\Exception\Refused`, `OAuthError`, `DeliveryFailed` | What the services refuse, with translation keys or OAuth errors. |
| `Domain\Model\*` | The rows of each module. |
| `Domain\Contract\*Repository` | The stores of each module. |
| `Domain\WebAuthn\RelyingParty` | WebAuthn: the options of both ceremonies, and their responses verified by phil/webauthn's `Verifier`. |
| `Domain\WebAuthn\AttestationStatement`, `AttestationPolicy`, `AttestationType` | The attestation of new passkeys and what the site accepts of it. |
| `Domain\Account\AccountState`, `AddressPurpose` | The states of an account and the purposes of its addresses. |
| `Application\Jose\Jws`, `Application\Jose\PrivateKey`, `Application\Jose\LoadedKeys`, `Domain\Jose\SigningAlgorithm` | JSON Web Signatures, the provider's keys loaded once, and their verification through `web-token/jwt-library`. |
| `Domain\Oidc\AuthorizationRequestParser`, `AuthorizationRequest`, `Pkce`, `QueryString`, `Scopes`, `TokenKind`, `ClientAuthMethod`, `SubjectType` | The provider's protocol. |
| `Domain\Totp\Totp`, `Domain\Security\RecoveryCodes`, `Domain\Security\LockoutPolicy` | One-time passwords, recovery codes, the lock. |
| `Domain\Encoding\Base64Url`, `Base32`, `Der` | Encodings. |
| `Domain\Exception\*` | The exceptions, all implementing `IdentityProviderException`; `VerificationFailed` and `AuthorizationError` also implement `Phil\Ddd\Exception\DomainError`. A value a model or a setting refuses throws `Phil\Ddd\Exception\InvalidValue`. |
| `Infrastructure\Federation\Contract\ExternalProvider` | The port of federated providers. |
| `Infrastructure\Federation\ExternalStart` | What it starts with: the answer that sends the person to the provider, and its `state`. |

## Services for the firewall

| Service | Role |
|---|---|
| `phil_identity_provider.user_provider` | The user provider of the accounts. |
| `phil_identity_provider.user_checker` | The user checker. |
| `Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator` | Sign-in with a passkey. |
| `Phil\IdentityProviderBundle\Infrastructure\Security\OneTimeCodeAuthenticator` | The code of the second step or of a re-authentication. |
| `Phil\IdentityProviderBundle\Infrastructure\Security\ExternalAuthenticator` | The callback of a federated provider. |
| `phil_identity_provider.re_authentication_entry_point` | The re-authentication entry point. |
| `phil_identity_provider.login_limiter` | With `login_limiter.enabled`, the limiter of `login_throttling`: per address, per identifier and address, per identifier. |
| `phil_identity_provider.registration_limiter` | With `registration.rate_limit.enabled`, the default, the limits of `/register` and of the verification emails. |

## Routes

| Module | Routes |
|---|---|
| `accounts` | `phil_identity_provider_register` `/register`, `_verify_email` `/verify-email`, `_confirm_email` `/confirm-email`, `_resend_verification` `/account/verification`, `_account` `/account`, `_account_profile` `/account/profile`, `_account_email` `/account/email` |
| `password` | `_forgot_password` `/forgot-password`, `_reset_password` `/reset-password`, `_account_password` `/account/password` |
| `passkeys` | `_passkeys` `/account/passkeys`, `_passkeys_options`, `_passkeys_register`, `_passkeys_rename`, `_passkeys_remove`, `_passkey_login_options` `/passkey/options`, `_passkey_login` `/passkey/login` |
| `totp` | `_totp` `/account/two-factor`, `_totp_confirm`, `_totp_disable`, `_challenge` `/two-factor`, `_code_check` `/two-factor/check` |
| `recovery_codes` | `_recovery_codes` `/account/two-factor/recovery-codes` |
| `login_link` | `_login_link` `/login/link`, `_login_link_check` `/login/link/check` (GET: the confirmation page; POST: the authenticator) |
| `sms` | `_phone` `/account/phone`, `_phone_start`, `_phone_confirm`, `_phone_remove` |
| `sessions` | `_sessions` `/account/sessions`, `_sessions_close`, `_sessions_close_others`, `_consent_withdraw` with `oidc` |
| `step_up` | `_reauthenticate` `/reauthenticate` |
| `activity` | `_activity` `/account/activity` |
| `external` | `_external` `/account/identities`, `_external_unlink`, `_external_link_confirm` `/account/identities/link/{provider}` (GET), `_external_link` (POST), `_external_start` `/login/with/{provider}`, `_external_callback` `/login/with/{provider}/callback` |
| `oidc` | `_oidc_discovery`, `_oidc_jwks`, `_oidc_authorize`, `_oidc_consent`, `_oidc_token`, `_oidc_revoke`, `_oidc_introspect`, `_oidc_userinfo`, `_oidc_end_session` |

Every name starts with `phil_identity_provider`.

## Tables

`phil_identity_account`, `phil_identity_address`, `phil_identity_passkey`, `phil_identity_totp`,
`phil_identity_recovery_codes`, `phil_identity_session`, `phil_identity_linked`, `phil_identity_client`,
`phil_identity_consent`, `phil_identity_code`, `phil_identity_token`, `phil_identity_revoked_family`,
`phil_identity_assertion`, `phil_identity_signing_key`, and `phil_identity_link_token` with `links.mode: stored`. Every
`account_id` column holds 36 characters, the identifier of `accounts.id_generator`.

`phil_identity_account.pending_email` holds the address that waits for its link, null when no change waits.

Every instant column is mapped as `datetime_utc_immutable`: written and read in UTC, whatever the time zone of the
process.

## Commands

| Command | Role |
|---|---|
| `phil:identity-provider:client:create` | Registers a client and shows its secret once; `--pkce-optional` lets a confidential client go without PKCE; `--jwks` registers its public keys in place of a secret; `--resource` names a resource it may ask tokens for; `--backchannel-logout-uri` the address of its logout tokens; `--sector-identifier` the host of its pairwise subjects. |
| `phil:identity-provider:client:keys` | Replaces the public keys a client signs its client assertions with. |
| `phil:identity-provider:client:list` | Lists the clients. |
| `phil:identity-provider:client:disable` | Disables a client, or rotates its secret with `--rotate-secret`. |
| `phil:identity-provider:rotate-keys` | Rotates the signing keys of the database; `--now` activates the pending key at once; with `oidc.signing_keys.automatic_rotation: false`, only `--force` or `--now` rotates. |
| `phil:identity-provider:seal-key` | Seals a private key file under `secrets.kms_key`, for the file source of signing keys; with `secrets.kms_key` set. |
| `phil:identity-provider:seal-signing-keys` | Encrypts under `secrets.kms_key` the signing keys an earlier version kept in clear in the database, which sign nothing until then; with the source `database`. |
| `phil:identity-provider:seal-totp-secrets` | Encrypts under `secrets.kms_key` the TOTP secrets an earlier version kept in clear, which open no code until then; with the module `totp`. |
| `phil:identity-provider:purge` | Removes expired codes, tokens, client assertions, link tokens and marks of revoked families, and closed or idle sessions. |

## Events

`IdentityEvent` carries an `IdentityEventType` — whose value is the action written to the audit trail, such as
`identity.account.registered`, `identity.sign_in.risky`, `identity.oidc.token_reuse` —, the account's identifier and
identifiers of what happened: a passkey, a session, a client, a provider. Never an address, a name, a code or a secret.
