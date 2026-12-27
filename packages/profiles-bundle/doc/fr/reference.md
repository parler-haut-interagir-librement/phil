<!-- phil-dev source-sha256=971e530f9a14728fadffdbd249b47a6de94a6027d2636636203079e6f0adcb10 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ProfilesBundle\PhilProfilesBundle` | Le bundle : sa configuration `phil_profiles`, ses services et son mapping Doctrine. |
| `Phil\ProfilesBundle\Application\Profiles` | La création, le changement de nom, les parties et leurs audiences, les champs, l'inscription à l'annuaire, l'effacement. |
| `Phil\ProfilesBundle\Application\ProfilePages` | La page vue par un lecteur, l'annuaire, le schema.org `Person`, l'historique des noms. |
| `Phil\ProfilesBundle\Application\ProfileView` | Un profil tel qu'un lecteur le voit. |
| `Phil\ProfilesBundle\Application\ShownField` | Un champ tel qu'un lecteur le voit. |
| `Phil\ProfilesBundle\Application\ShownLink` | Un lien tel qu'un lecteur le voit, et le moment de sa vérification. |
| `Phil\ProfilesBundle\Application\DirectoryEntry` | Un profil dans l'annuaire. |
| `Phil\ProfilesBundle\Application\LinkVerifier` | La vérification des liens d'un profil par `rel="me"`. |
| `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` | Si un profil est caché à un lecteur au-delà de son audience. |
| `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` | Si une page liée renvoie vers la page d'un profil. |
| `Phil\ProfilesBundle\Domain\Model\Profile` | Un profil et ses parties, gardés dans `phil_profiles_profile`. |
| `Phil\ProfilesBundle\Domain\Model\ProfileField` | La valeur d'un champ pour un membre, gardée dans `phil_profiles_field`. |
| `Phil\ProfilesBundle\Domain\Model\DisplayNameChange` | Un nom qu'un membre a quitté, gardé dans `phil_profiles_name_change`. |
| `Phil\ProfilesBundle\Domain\ValueObject\Viewer` | Un visiteur, un membre ou un modérateur. |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition` | Un champ que l'application déclare. |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions` | Les champs que l'application déclare, par nom. |
| `Phil\ProfilesBundle\Domain\Enum\Audience` | Public, membres ou moi seul. |
| `Phil\ProfilesBundle\Domain\Enum\FieldType` | Ligne, texte, adresse ou choix. |
| `Phil\ProfilesBundle\Domain\Identifier` | Les règles et les bornes des valeurs que le paquet garde. |
| `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` | Où sont gardés les profils, les champs et l'historique des noms. |
| `Phil\ProfilesBundle\Domain\Event\ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged`, `ProfileErased` | Un profil a été créé, modifié, renommé ou effacé. |
| `Phil\ProfilesBundle\Domain\Exception\ProfilesExceptionInterface` | Toutes les exceptions du paquet. |
| `Phil\ProfilesBundle\Domain\Exception\InvalidProfile` | Une valeur enfreint une règle. |
| `Phil\ProfilesBundle\Domain\Exception\ProfileNotFound`, `ProfileExists` | Le membre n'a aucun profil, ou en a déjà un. |
| `Phil\ProfilesBundle\Domain\Exception\ActionNotAllowed` | Le lecteur n'a pas le droit de lire l'historique des noms. |
| `Phil\ProfilesBundle\Infrastructure\Doctrine\DoctrineProfileRepository` | Le dépôt Doctrine. |
| `Phil\ProfilesBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository` | Le dépôt en mémoire, pour les tests. |
| `Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess` | Ne cache aucun profil au-delà de son audience. |
| `Phil\ProfilesBundle\Infrastructure\Access\UserBlocksProfileAccess` | Cache un profil aux membres que son propriétaire bloque avec `phil/user-blocks`. |
| `Phil\ProfilesBundle\Infrastructure\Http\HttpLinkChecker` | Récupère une page liée avec le client HTTP de Symfony et lit ses liens `rel="me"`. |
| `Phil\ProfilesBundle\Infrastructure\Privacy\ProfilesPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'un membre, module `profiles`. |
| `Phil\ProfilesBundle\Infrastructure\Html\RelMe` | Lit les liens `rel="me"` d'une page de HTML. |

## Services

| Service | Public |
|---|---|
| `Phil\ProfilesBundle\Application\Profiles` | Oui |
| `Phil\ProfilesBundle\Application\ProfilePages` | Oui |
| `Phil\ProfilesBundle\Application\LinkVerifier` | Oui, avec `link_verification` |
| `Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions` | Oui |
| `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` | Oui, un alias |
| `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` | Oui, un alias |
| `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` | Oui, un alias, avec `link_verification` |
| `phil_profiles.clock` | Non : l'horloge, `Symfony\Component\Clock\Clock::get()` |
| `phil_profiles.http_client` | Non : le client HTTP enveloppé dans `NoPrivateNetworkHttpClient` |
