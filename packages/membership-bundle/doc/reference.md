# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\MembershipBundle\PhilMembershipBundle` | The bundle: its configuration `phil_membership`, the Doctrine mapping and its services. |
| `Phil\MembershipBundle\Application\Memberships` | What changes a membership: grant, renew, extend from a source, cancel, attach members, record and release uses. |
| `Phil\MembershipBundle\Application\Standing` | Where members stand: status, roster, quotas, products, member cards. |
| `Phil\MembershipBundle\Application\RenewalReminders` | Dispatches `MembershipExpiring` once per end. |
| `Phil\MembershipBundle\Application\ConfiguredLevels` | Reads the configured levels into a catalogue. |
| `Phil\MembershipBundle\Domain\Level\MembershipLevel` | A level: term, grace, uses, attached members, quotas, products, offers. |
| `Phil\MembershipBundle\Domain\Level\Term` | Where a level's periods end; `TermKind` names its kinds. |
| `Phil\MembershipBundle\Domain\Level\LevelCatalog` | The levels, by code, by offer, by product. |
| `Phil\MembershipBundle\Domain\Model\Membership` | A member's membership, mapped on `phil_membership`. |
| `Phil\MembershipBundle\Domain\Model\AttachedMember` | A member attached to a membership, mapped on `phil_membership_attached`. |
| `Phil\MembershipBundle\Domain\Model\MembershipUse` | A use a membership served, mapped on `phil_membership_use`. |
| `Phil\MembershipBundle\Domain\Membership\MembershipStatus` | The computed statuses, and which are in good standing. |
| `Phil\MembershipBundle\Domain\Membership\Source` and `SourceKind` | Where a membership comes from. |
| `Phil\MembershipBundle\Domain\Membership\Quota` | A quota and its provenance. |
| `Phil\MembershipBundle\Domain\Membership\CardCode` and `CardCheck` | A member card's code, and what scanning it tells. |
| `Phil\MembershipBundle\Domain\Contract\MembershipRepository` | The port of the storage. |
| `Phil\MembershipBundle\Domain\Event\MembershipGranted`, `MembershipExtended`, `MembershipCancelled`, `MembershipExpiring` | The events of a membership's life, on `MembershipEvent`. |
| `Phil\MembershipBundle\Domain\Exception\MembershipRefused` | What the domain throws. |
| `Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository` | The storage on the Doctrine ORM. |
| `Phil\MembershipBundle\Infrastructure\Commerce\SubscriptionMemberships` | The listener of phil/commerce-subscription-bundle's events. |
| `Phil\MembershipBundle\Infrastructure\Commerce\AttachedOrganizations` | The organizations of phil/commerce-subscription-bundle, read from attached members. |
| `Phil\MembershipBundle\Infrastructure\Http\CardController` | The JSON address of a member card, route `phil_membership_card`. |
| `Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand` | `phil:membership:remind-renewals`. |
| `Phil\MembershipBundle\Infrastructure\Privacy\MembershipPrivacy` | The memberships in an access request. |
