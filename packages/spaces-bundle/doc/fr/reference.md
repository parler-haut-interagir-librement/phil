<!-- phil-dev source-sha256=084eb9eafd86261e051f1a25c1a49b091518f54218c803885461528bf5d5269f -->
# Référence

## Services

| Service | Ce que c'est |
|---|---|
| `Phil\Spaces\Spaces` | Le service de la librairie : activer, désactiver, régler, ordonner les onglets, donner les rôles, oublier. Public. |
| `Phil\Spaces\ModuleRegistry` | Tous les modules, de la configuration puis des services étiquetés. Public. |
| `Phil\Spaces\Contract\SpaceStoreInterface` | Le magasin, retenu le temps d'une requête. Public. |
| `phil_spaces.store` | Le magasin lui-même : Doctrine ou mémoire. |
| `SpaceAccess` | Ce qu'une personne peut faire dans un espace : `manages()`, `allows()`. Public. |
| `SpaceAdministration` | Les changements des pages, chacun refusé quand l'espace a changé depuis son affichage ; il ne vérifie aucun droit. Public. |

## Classes

| Classe | Rôle |
|---|---|
| `Application\Contract\SpaceKindInterface` | Une sorte d'espace, décrite par l'application. |
| `Application\SpaceKinds` | Les sortes décrites, par nom. |
| `Application\TabMove` | Monter ou descendre. |
| `Application\Exception\DuplicateSpaceKind` | Deux services décrivent la même sorte. |
| `Domain\Model\StoredSpace` | La rangée d'un espace, dans `phil_spaces_space`. |
| `Infrastructure\Doctrine\DoctrineSpaceStore` | Le magasin, par une mise à jour conditionnelle sur la version. |
| `Infrastructure\RequestSpaceStore` | Retient les espaces lus jusqu'à la fin de la requête ou du message. |
| `Infrastructure\DependencyInjection\ModuleRegistryFactory` | Construit le registre. |
| `Infrastructure\Security\SpaceVoter` | Les permissions des modules, et `PHIL_SPACES_MANAGE`. |
| `Infrastructure\Twig\SpacesExtension` | `space_ref(kind, id)` et `space_view(kind, id)`. |
| `Infrastructure\Http\SpaceModulesController` | Les pages. |
| `Infrastructure\Http\SpaceGuard` | Le droit et le jeton CSRF de chaque page. |
| `Infrastructure\Http\ModuleList` | Ce que liste la page des modules. |
| `Infrastructure\Http\ModuleLabels` | Les mots des modules. |
| `Infrastructure\Http\SettingsForm` | Les réglages en champs, et retour. |

## Routes

| Route | Méthode |
|---|---|
| `phil_spaces_modules` | `GET` |
| `phil_spaces_module_enable`, `phil_spaces_module_disable` | `POST` |
| `phil_spaces_module_settings`, `phil_spaces_module_permissions` | `GET`, `POST` |
| `phil_spaces_tab_move`, `phil_spaces_tabs_reset` | `POST` |

Un changement répond `303`. Un espace changé entre-temps répond `409`, une valeur ou un changement refusé `422`, un
mauvais jeton CSRF ou un formulaire coupé `400`, une personne qui ne gère pas l'espace `403`. Un espace qui n'existe pas
répond `404`, seulement à qui votre propre voteur admet partout.

## Bornes

La librairie les fixe : 256 modules, 64 réglages et 64 permissions par module, 1 024 permissions données par un espace.
Les choix d'un espace tiennent dans 1 Mio ; au-delà, le changement est refusé.
