# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Invitations` | The service: invite, share, open, accept, decline, resend, revoke, list, count what remains, purge. |
| `InvitationPolicy` | The validity, the quotas per inviter, the sends again and the default uses of a shared link. |
| `Invitation` | An invitation as the store holds it, and its status at a moment. |
| `InvitationKind` | `Personal` or `Shared`. |
| `InvitationStatus` | `Pending`, `Accepted`, `Full`, `Declined`, `Revoked` or `Expired`. |
| `Grant` | The role and the groups accepting gives, kept as JSON. |
| `IssuedInvitation` | An invitation with its token and link in clear, hidden from dumps, never serialized. |
| `OpenedInvitation` | An invitation read from its link, with its status. |
| `Acceptor` | The person who accepts: a member and the address the application verified. |
| `Acceptance` | One person who accepted, and when. |
| `AcceptedInvitation` | The invitation after the use, the acceptance, and whether this call recorded it. |
| `AcceptOutcome` | What a store's atomic acceptance did. |
| `Refusal` | Why an invitation cannot be accepted or declined, with its explanation. |
| `EmailAddress` | An email address read strictly, in the one form the library compares. |
| `AddressHasher` | The keyed hash of an address, apart from the token hashes. |
| `Identifier` | The checks of scopes, members and invitation identifiers. |
| `InMemoryInvitationStore` | The store in memory, for tests and scripts. |
| `Contract\InvitationStoreInterface` | Where the invitations live, each change atomic. |
| `Dbal\DbalInvitationStore` | The store in two tables of a Doctrine DBAL connection. |
| `Exception\InvitationsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidInvitation` | A value out of its bounds. |
| `Exception\AlreadyInvited` | The address holds a pending or an accepted invitation to the scope. |
| `Exception\QuotaExceeded` | The inviter reached a limit, or the invitation was resent as often as allowed. |
| `Exception\AcceptanceRefused` | An invitation the person cannot accept, with its `Refusal`. |
| `Exception\UnknownInvitation` | No invitation has this identifier. |
