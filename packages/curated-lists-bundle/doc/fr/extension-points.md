<!-- phil-dev source-sha256=03f3f8a8fda3b646fd88386dd1833551f9aa1787217e6cb2d39e47d660144348 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Choisir qui contribue à une liste ouverte | Mettez `contribution.service` sur un service qui implémente `Phil\CuratedLists\Contract\ContributionPolicyInterface` ; il remplace la règle |
| Montrer un élément dans les exports et sur les pages | Mettez `item_presenter` sur un service qui implémente `Phil\CuratedLists\Contract\ItemPresenterInterface` |
| Nommer les membres sur les pages | Mettez `pages.directory` sur un `MemberDirectoryInterface` : voir [les pages](pages.md) |
| Trouver un collaborateur par son nom | Mettez `pages.member_finder` sur un `MemberFinderInterface` : voir [les pages](pages.md) |
| Nommer le membre connecté | Mettez `pages.current_member` sur un `CurrentMemberInterface` |
| Changer une page | Remplacez son gabarit dans `templates/bundles/PhilCuratedListsBundle/` |
| Garder les listes ailleurs | Faites de `Phil\CuratedLists\Contract\CuratedListsStoreInterface` un alias de votre magasin, et mettez `privacy: false` : le bundle ne répond à phil/privacy-bundle que pour les tables Doctrine, répondez pour les vôtres |
| Réagir à un changement | Écoutez les événements de phil/curated-lists (`ListCreated`, `EntryAdded`, …) sur le répartiteur d'événements de Symfony ; ils ne portent que des identifiants |
