# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\GuardianConsentBundle\PhilGuardianConsentBundle` | The bundle: its configuration `phil_guardian_consent`, the mapping of its models and its services. |
| `Phil\GuardianConsentBundle\Application\Contract\CurrentMember` | Gives the member signed in, or none. |
| `Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers` | Names a guardian from their address. |
| `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory` | Gives a member's name and address, or none. |
| `Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers` | The `GuardianIdentifiers` by HMAC-SHA256 under `guardian_key`. |
| `Phil\GuardianConsentBundle\Application\NoMemberDirectory` | The `MemberDirectory` that knows no member: the default. |
| `Phil\GuardianConsentBundle\Application\FeatureCatalog` | The features of `features`, with their labels, in their order. |
| `Phil\GuardianConsentBundle\Application\ConfiguredJurisdictions` | Builds the library's `Jurisdictions` from `jurisdictions`. |
| `Phil\GuardianConsentBundle\Domain\Model\MinorRecord` | The row of a minor. |
| `Phil\GuardianConsentBundle\Domain\Model\RequestRecord` | The row of a request. |
| `Phil\GuardianConsentBundle\Domain\Model\ProofRecord` | The row of a proof, in the order it was recorded. |
| `Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord` | A row the library no longer reads, changed outside the bundle. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore` | The library's `MinorStore` on Doctrine ORM. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore` | The library's `RequestStore`; consuming a request deletes it in one statement, so that a link answers once. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore` | The library's `ProofStore`, appended to only. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineTransactions` | The library's `Transactions` on the connection of the entity manager. |
| `Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier` | The library's `Notifier` by Mailer's transports. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\MemberController` | The member's pages, `/request` and `/handover`. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController` | The guardian's page, `/confirm/{token}`. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\Pages` | Renders a page in the layout, sealed for the guardian's. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\FormGuard` | The CSRF token of the member's forms. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\TickedFeatures` | Reads the names of the features ticked in a posted form, leaving out a field shaped by hand. |
| `Phil\GuardianConsentBundle\Infrastructure\Security\TokenCurrentMember` | The `CurrentMember` from the identifier of the Symfony user signed in: the default. |
| `Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand` | `phil:guardian-consent:sweep [--limit=100]`: erases the requests past their retention and tells the members who reached the age of consent. |
| `Phil\GuardianConsentBundle\Infrastructure\Privacy\GuardianConsentPrivacy` | The exporter and eraser of phil/privacy-bundle, module `guardian_consent`. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\GuardianConsent\GuardianConsent` | yes | The library, on the bundle's stores and notifier. |
| `Phil\GuardianConsent\Contract\SubjectRights` | yes | The export and erasure of the library. |
| `Phil\GuardianConsent\Contract\MinorStore`, `RequestStore`, `ProofStore`, `Transactions` | no | Aliases of the Doctrine ones. |
| `Phil\GuardianConsent\Contract\Notifier`, `GuardianLink` | no | Aliases of `MailerNotifier` and `NoGuardianLink`, or of the services the configuration names. |
| `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory`, `CurrentMember`, `GuardianIdentifiers` | no | Aliases of the defaults, or of the services the configuration names. |
