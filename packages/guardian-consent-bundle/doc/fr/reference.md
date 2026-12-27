<!-- phil-dev source-sha256=8f72a548b149c9ca25f54a61a6a797395098435f84b5a31fd558d0fcf0ca9c2d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\GuardianConsentBundle\PhilGuardianConsentBundle` | Le bundle : sa configuration `phil_guardian_consent`, le mappage de ses modèles et ses services. |
| `Phil\GuardianConsentBundle\Application\Contract\CurrentMember` | Donne le membre connecté, ou aucun. |
| `Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers` | Nomme un parent à partir de son adresse. |
| `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory` | Donne le nom et l'adresse d'un membre, ou aucun. |
| `Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers` | Les `GuardianIdentifiers` par HMAC-SHA256 sous `guardian_key`. |
| `Phil\GuardianConsentBundle\Application\NoMemberDirectory` | Le `MemberDirectory` qui ne connaît aucun membre : le défaut. |
| `Phil\GuardianConsentBundle\Application\FeatureCatalog` | Les fonctionnalités de `features`, avec leurs libellés, dans leur ordre. |
| `Phil\GuardianConsentBundle\Application\ConfiguredJurisdictions` | Construit les `Jurisdictions` de la bibliothèque à partir de `jurisdictions`. |
| `Phil\GuardianConsentBundle\Domain\Model\MinorRecord` | La ligne d'un mineur. |
| `Phil\GuardianConsentBundle\Domain\Model\RequestRecord` | La ligne d'une demande. |
| `Phil\GuardianConsentBundle\Domain\Model\ProofRecord` | La ligne d'une preuve, dans l'ordre de son enregistrement. |
| `Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord` | Une ligne que la bibliothèque ne lit plus, changée hors du bundle. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore` | Le `MinorStore` de la bibliothèque sur Doctrine ORM. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore` | Le `RequestStore` de la bibliothèque ; consommer une demande la supprime en une seule requête, pour qu'un lien ne réponde qu'une fois. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore` | Le `ProofStore` de la bibliothèque, auquel on ne fait qu'ajouter. |
| `Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineTransactions` | Les `Transactions` de la bibliothèque sur la connexion du gestionnaire d'entités. |
| `Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier` | Le `Notifier` de la bibliothèque par les transports de Mailer. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\MemberController` | Les pages du membre, `/request` et `/handover`. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController` | La page du parent, `/confirm/{token}`. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\Pages` | Rend une page dans la mise en page, scellée pour celles du parent. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\FormGuard` | Le jeton CSRF des formulaires du membre. |
| `Phil\GuardianConsentBundle\Infrastructure\Http\TickedFeatures` | Lit les noms des fonctionnalités cochées dans un formulaire envoyé, sans un champ façonné à la main. |
| `Phil\GuardianConsentBundle\Infrastructure\Security\TokenCurrentMember` | Le `CurrentMember` tiré de l'identifiant de l'utilisateur Symfony connecté : le défaut. |
| `Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand` | `phil:guardian-consent:sweep [--limit=100]` : efface les demandes au-delà de leur conservation et avise les membres qui ont atteint l'âge du consentement. |
| `Phil\GuardianConsentBundle\Infrastructure\Privacy\GuardianConsentPrivacy` | L'exportateur et l'effaceur de phil/privacy-bundle, module `guardian_consent`. |

## Services

| Service | Public | Ce que c'est |
|---|---|---|
| `Phil\GuardianConsent\GuardianConsent` | oui | La bibliothèque, sur les magasins et le service de notification du bundle. |
| `Phil\GuardianConsent\Contract\SubjectRights` | oui | L'export et l'effacement de la bibliothèque. |
| `Phil\GuardianConsent\Contract\MinorStore`, `RequestStore`, `ProofStore`, `Transactions` | non | Des alias vers ceux de Doctrine. |
| `Phil\GuardianConsent\Contract\Notifier`, `GuardianLink` | non | Des alias vers `MailerNotifier` et `NoGuardianLink`, ou vers les services que nomme la configuration. |
| `Phil\GuardianConsentBundle\Application\Contract\MemberDirectory`, `CurrentMember`, `GuardianIdentifiers` | non | Des alias vers les défauts, ou vers les services que nomme la configuration. |
