<!-- phil-dev source-sha256=22a496965862305b26709bec3518fdcfbacc9798ddf8d817c0b0cc04af94f821 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\MembershipBundle\PhilMembershipBundle` | Le bundle : sa configuration `phil_membership`, le mappage Doctrine et ses services. |
| `Phil\MembershipBundle\Application\Memberships` | Ce qui change une adhésion : accorder, renouveler, prolonger par une provenance, annuler, rattacher des membres, consigner et rendre des usages. |
| `Phil\MembershipBundle\Application\Standing` | Où en sont les membres : statut, liste, quotas, produits, cartes de membre. |
| `Phil\MembershipBundle\Application\RenewalReminders` | Émet `MembershipExpiring` une fois par échéance. |
| `Phil\MembershipBundle\Application\ConfiguredLevels` | Lit les niveaux configurés en un catalogue. |
| `Phil\MembershipBundle\Domain\Level\MembershipLevel` | Un niveau : durée, grâce, usages, membres rattachés, quotas, produits, offres. |
| `Phil\MembershipBundle\Domain\Level\Term` | Où finissent les périodes d'un niveau ; `TermKind` nomme ses genres. |
| `Phil\MembershipBundle\Domain\Level\LevelCatalog` | Les niveaux, par code, par offre, par produit. |
| `Phil\MembershipBundle\Domain\Model\Membership` | L'adhésion d'un membre, mappée sur `phil_membership`. |
| `Phil\MembershipBundle\Domain\Model\AttachedMember` | Un membre rattaché à une adhésion, mappé sur `phil_membership_attached`. |
| `Phil\MembershipBundle\Domain\Model\MembershipUse` | Un usage qu'a servi une adhésion, mappé sur `phil_membership_use`. |
| `Phil\MembershipBundle\Domain\Membership\MembershipStatus` | Les statuts calculés, et lesquels sont en règle. |
| `Phil\MembershipBundle\Domain\Membership\Source` et `SourceKind` | D'où vient une adhésion. |
| `Phil\MembershipBundle\Domain\Membership\Quota` | Un quota et sa provenance. |
| `Phil\MembershipBundle\Domain\Membership\CardCode` et `CardCheck` | Le code d'une carte de membre, et ce que dit son scan. |
| `Phil\MembershipBundle\Domain\Contract\MembershipRepository` | Le port du stockage. |
| `Phil\MembershipBundle\Domain\Event\MembershipGranted`, `MembershipExtended`, `MembershipCancelled`, `MembershipExpiring` | Les événements de la vie d'une adhésion, sur `MembershipEvent`. |
| `Phil\MembershipBundle\Domain\Exception\MembershipRefused` | Ce que lève le Domain. |
| `Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository` | Le stockage sur Doctrine ORM. |
| `Phil\MembershipBundle\Infrastructure\Commerce\SubscriptionMemberships` | L'écouteur des événements de phil/commerce-subscription-bundle. |
| `Phil\MembershipBundle\Infrastructure\Commerce\AttachedOrganizations` | Les organisations de phil/commerce-subscription-bundle, lues dans les membres rattachés. |
| `Phil\MembershipBundle\Infrastructure\Http\CardController` | L'adresse JSON d'une carte de membre, route `phil_membership_card`. |
| `Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand` | `phil:membership:remind-renewals`. |
| `Phil\MembershipBundle\Infrastructure\Privacy\MembershipPrivacy` | Les adhésions dans une demande d'accès. |
