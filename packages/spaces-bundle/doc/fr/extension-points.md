<!-- phil-dev source-sha256=05001b5a2fbd2077628ef03d0af4feb1f705c805de4afc0b4cace602ce73f8b3 -->
# Points d'extension

| Pour… | Faites ceci |
|---|---|
| Décrire une sorte d'espace | Implémentez `SpaceKindInterface` ; étiquette `phil_spaces.kind`, ou autoconfiguration. |
| Ajouter un module | Déclarez un `Phil\Spaces\ModuleDefinition` dans la configuration ou en service ; étiquette `phil_spaces.module`, ou autoconfiguration. |
| Garder les choix ailleurs | Implémentez `Phil\Spaces\Contract\SpaceStoreInterface` et donnez à votre service l'identifiant `phil_spaces.store`. |
| Laisser d'autres personnes gérer un espace | Ajoutez un voteur qui accorde `PHIL_SPACES_MANAGE` sur un `SpaceRef`. |
| Changer l'allure des pages | Nommez votre gabarit dans `pages.layout`, ou remplacez un gabarit dans `templates/bundles/PhilSpacesBundle/`. |
| Changer les mots des pages | Remplacez le domaine `phil_spaces` dans vos `translations/`. |

## Événements

La librairie les envoie après chaque changement, avec des identifiants seulement : `ModuleEnabled`, `ModuleDisabled`,
`ModuleConfigured`, `PermissionRolesChanged` et `TabsReordered`, dans `Phil\Spaces\Event`. Aucun ne nomme la personne
qui a fait le changement ; un écouteur qui en a besoin lit le jeton de sécurité.

## Stabilité

Jusqu'à la 1.0, chacun peut changer dans une version mineure, et le [journal](../../CHANGELOG.fr.md) le dit. Les classes
qui ne sont pas nommées ici sont internes.
