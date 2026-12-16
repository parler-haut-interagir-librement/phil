<!-- phil-dev source-sha256=b2a9e206d285d538ce7c884f7cfa195714cff9855029aab5afd3877fe5ced858 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Cacher un profil à certains lecteurs | Implémentez `Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface` — `hides($owner, $viewer)` — et nommez le service dans `access`. On ne le consulte jamais au sujet du propriétaire ni des modérateurs. |
| Cacher les profils aux membres que leurs propriétaires bloquent | Nommez un service `Phil\UserBlocks\UserBlocks` dans `user_blocks`. |
| Vérifier les liens autrement | Implémentez `Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface` et nommez le service dans `link_verification.checker`. |
| Garder les profils ailleurs que dans Doctrine | Créez un alias de `Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface` vers votre propre service ; sa `markVerified()` lit et écrit le profil en une seule étape atomique. |
| Réagir à un changement | Écoutez `ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged` ou `ProfileErased` ; chacun ne porte que l'identifiant du membre, et un écouteur lit le reste dans les services. |
| Produire le rendu de la page et de l'annuaire | Rendez `@PhilProfiles/profile.html.twig` et `directory.html.twig` depuis vos contrôleurs, voyez [Gabarits](templates.md), ou lisez `ProfilePages::view()`, `directory()` et `personJsonLd()` dans vos propres gabarits. |

Les noms des audiences et des types de champs font partie du comportement que le CHANGELOG rapporte.
