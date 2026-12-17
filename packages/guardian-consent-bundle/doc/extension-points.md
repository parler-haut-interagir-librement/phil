# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Send the confirmation another way | Name your `Phil\GuardianConsent\Contract\Notifier` in `notifier`, and unset `mailer` |
| Let the adults who manage an account withdraw | Name your `Phil\GuardianConsent\Contract\GuardianLink` in `guardian_link` |
| Give the guardian the member's name, and the member their handover notice | Name your `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory` in `member_directory` |
| Find the member signed in otherwise than by the Symfony user's identifier | Name your `Phil\GuardianConsentBundle\Application\Contract\CurrentMember` in `current_member` |
| Change a page or an email | Override its template, as [Pages and messages](pages.md) lists them |
| React to a consent | Listen to the events of phil/guardian-consent on the event dispatcher: `ConsentRequested`, `ConsentDecided`, `ConsentRevoked`, `HandoverDue`, `HandoverCompleted`, `RequestErased` |
| Register, ask, revoke | Inject `Phil\GuardianConsent\GuardianConsent`, public in the container |
| Export and erase | Inject `Phil\GuardianConsent\Contract\SubjectRights`, public in the container |

The stores and the transactions are those of the library's contracts, `MinorStore`, `RequestStore`, `ProofStore` and
`Transactions`, aliased to the Doctrine ones: an alias of the application replaces them.
