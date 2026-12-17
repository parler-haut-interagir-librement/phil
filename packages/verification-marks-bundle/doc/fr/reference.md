<!-- phil-dev source-sha256=ac16adabc4b4366440c9a534eba37baad6ba8483b1d526a3d84525b2618c0c88 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\VerificationMarksBundle\PhilVerificationMarksBundle` | Le bundle : sa configuration `phil_verification_marks` et ses services. |
| `Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface` | Le membre connecté, et le membre que nomme un vérificateur. |
| `Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface` | L'adresse du profil d'un sujet, vers laquelle un site renvoie. |
| `Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface` | Les enregistrements TXT d'un nom. |
| `Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface` | Le nom de l'organisation d'une marque d'appartenance. |
| `Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface` | Un magasin qui retire les défis de domaine expirés. |
| `Phil\VerificationMarksBundle\Application\Message\RecheckMarks` | Le message qui vérifie de nouveau un lot de liens et de domaines. |
| `Phil\VerificationMarksBundle\Application\RecheckReport` | Ce qu'a trouvé un tour de revérifications. |
| `Phil\VerificationMarksBundle\Application\Exception\VerificationMarksBundleExceptionInterface` | Toute exception du bundle. |
| `Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable` | Un site, un fichier ou les enregistrements d'un domaine qui n'ont pas pu être lus. |
| `Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists` | Une seconde marque en vigueur de la même déclaration. |
| `Phil\VerificationMarksBundle\Application\Exception\StoredMarkUnreadable` | Une ligne des tables que le bundle n'a jamais écrite. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore` | Le magasin sur Doctrine DBAL, qui tient un sujet à cinquante marques en vigueur et purge les défis expirés. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables` | Les tables et leurs index, décrits une fois. |
| `Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks` | Lit les preuves et les donne à la bibliothèque : un lien, un domaine, les revérifications. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\SafeProofReader` | Lit une page ou un fichier de preuve par phil/safe-http. |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\DnsGetRecordTxt` | Les enregistrements TXT par `dns_get_record()`. |
| `Phil\VerificationMarksBundle\Infrastructure\Routing\RouteProfileAddresses` | L'adresse du profil à partir d'une route. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksController` | Les marques du membre, et les formulaires pour prouver, déclarer et retirer. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController` | Les formulaires pour accorder, reconnaître et révoquer, après une connexion récente. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Access` | Le membre connecté, et le membre nommé dans un formulaire. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard` | Le jeton CSRF des formulaires. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Pages` | Les pages rendues dans leur mise en page. |
| `Phil\VerificationMarksBundle\Infrastructure\Http\Refusal` | Pourquoi un formulaire a été refusé : son message et son statut. |
| `Phil\VerificationMarksBundle\Infrastructure\Security\TokenMemberDirectory` | L'annuaire par défaut, sur l'utilisateur Symfony. |
| `Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension` | Les fonctions `verification_marks()`, `is_automated_account()` et `verification_mark_organization()`. |
| `Phil\VerificationMarksBundle\Infrastructure\Organizations\OrganizationsBundleNames` | Les noms des organisations de phil/organizations-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument` | Le fichier de preuve du domaine de ce site, un document de phil/well-known-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\Messenger\RecheckMarksHandler` | Fait un tour de revérifications sur `RecheckMarks`. |
| `Phil\VerificationMarksBundle\Infrastructure\Scheduler\VerificationMarksSchedule` | L'horaire `phil_verification_marks`. |
| `Phil\VerificationMarksBundle\Infrastructure\Console\RecheckCommand` | La commande `phil:verification-marks:recheck`. |
| `Phil\VerificationMarksBundle\Infrastructure\Privacy\VerificationMarksPrivacy` | Le module `verification_marks` de phil/privacy-bundle. |
| `Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass` | Arrête la construction avec des pages sans protection CSRF ou sans Security, ou un fichier de preuve sans phil/well-known-bundle. |

## Services

| Service | Public | Ce que c'est |
|---|---|---|
| `Phil\VerificationMarks\VerificationMarks` | oui | Le service de la bibliothèque |
| `Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks` | oui | Les lectures des preuves |
| `Phil\VerificationMarks\Contract\VerificationMarksStoreInterface` | oui | Alias du magasin |
| `Phil\VerificationMarks\Contract\VerifierPolicyInterface` | oui | Alias de la règle |
| `phil_verification_marks.http_client` | non | Le `SafeHttpClient` des lectures |
| `Phil\VerificationMarksBundle\Infrastructure\Http\MarksController`, `VerifierController` | oui | Les pages |
