# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Services to give or replace

| Service | Default | To |
|---|---|---|
| `Phil\VerificationMarks\Contract\VerifierPolicyInterface` | `NamedVerifiers` on `verifiers` and `spokespeople` | Let a role of the application grant marks, or a group speak for its members |
| `Phil\VerificationMarks\Contract\VerificationMarksStoreInterface` | `DbalVerificationMarksStore`, or `InMemoryVerificationMarksStore` | Keep the marks elsewhere |
| `Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface` | `RouteProfileAddresses` on `profile.route`, or none | Give the profile address a site links back to |
| `Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface` | `DnsGetRecordTxt` | Read the TXT records through another resolver |
| `Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface` | `TokenMemberDirectory` | Name the member signed in, and find a member from a handle |
| `Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface` | `OrganizationsBundleNames` with phil/organizations-bundle, or none | Show the name of an organization in place of its key |

Name them in the configuration (`policy`, `profile.service`, `dns.resolver`, `members`, `organizations.names`), or alias
the interface to your service. The HTTP client of the reads is `phil_verification_marks.http_client`, a `SafeHttpClient`
on the application's `http_client`.

A store of the application's own that implements
`Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface` has its expired domain challenges removed
at each round of rechecks, as the Doctrine store has.

## Well-known documents

With `well_known` on, `ProofFileDocument` is a document of phil/well-known-bundle, tagged `phil_well_known.document` at
the path `<name>.txt`: its route is `phil_well_known_<name>_txt`, its other characters as `_`.

## Events

The library dispatches its events on the Symfony event dispatcher, with identifiers only: `MarkIssued` and
`MarkRevoked`. Telling a member that a verifier granted them a mark, or that a recheck took their site off, and writing
the audit trail are listeners of the application on these events.

## Messages

| Message | Handled by | Sent by |
|---|---|---|
| `Phil\VerificationMarksBundle\Application\Message\RecheckMarks` | `RecheckMarksHandler` | The schedule `phil_verification_marks` |

## Templates and translations

Override a template under `templates/bundles/PhilVerificationMarksBundle/`, or give the pages your layout through
`layout`. `_marks.html.twig`, the marks beside a name, is the one an application most often replaces: the pages include
it too, so `templates/bundles/PhilVerificationMarksBundle/_marks.html.twig` changes them everywhere. Its variable is
`marks`; the function `verification_mark_organization(mark.claim)` gives the name of the organization of a membership
mark, or its key. The messages are in the domain `phil_verification_marks`.
