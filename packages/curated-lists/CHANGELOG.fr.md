<!-- phil-dev source-sha256=88f78e3eee478ddb5b3a15cdd7645c2ea734198016fd180b30eae9bd6adb5ba1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/curated-lists` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

### Ajouté

- `CuratedLists`, le service : `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `publicListsOf()`,
  `listsCuratedBy()`, `listsContaining()`, `addCollaborator()`, `removeCollaborator()`, `add()`, `annotate()`,
  `remove()`, `move()`, `entries()`, `entryOf()`, `exportOf()`, `forgetMember()` et `forgetItem()` ; deux cents
  listes par membre, vingt collaborateurs et 1 000 entrées par liste.
- `ListDefinition` : un titre de 1 à 100 caractères sur une ligne, une description d'au plus 1 000 caractères, un
  accès et le fait que la liste soit classée ; `fromArray()` la lit strictement, `toArray()` la rend.
- `Access` : privée, par défaut, fermée ou ouverte.
- `CuratedList`, une liste tenue : son identifiant, un ULID, son propriétaire, sa définition, ses collaborateurs, quand
  elle a été créée et modifiée pour la dernière fois ; `isCurator()`, `isPublic()`, `isVisibleTo()`,
  `withDefinition()`, `withCollaborators()`, `toArray()`.
- `Entry`, un élément sur une liste avec une note d'au plus 1 000 caractères, qui l'a ajouté et quand ; `note()`,
  `withNote()`, `toArray()`.
- `ItemRef`, un élément de l'application par son type et son identifiant, jamais copié ; `key()`, `equals()`.
- Une liste privée dont le membre n'est pas curateur se lit comme une liste qui n'existe pas : `Exception\ListNotFound`
  dans les deux cas.
- `Contract\ContributionPolicyInterface`, consultée avant qu'un membre qui n'est pas curateur d'une liste ouverte y
  ajoute, et `CuratorsOnlyPolicy`, la règle par défaut, qui refuse tout membre qui n'est pas curateur de la liste tant
  que l'application ne branche pas sa règle ; `AnyMemberPolicy` laisse ajouter tout membre, à dessein ;
  `Exception\ContributionRefused` ne donne aucune raison.
- `Export\MarkdownExport` et `Export\OpmlExport`, avec `Contract\ItemPresenterInterface` et `ItemView`, le libellé et
  l'adresse web d'un élément, rendus sûrs.
- `Contract\CuratedListsStoreInterface` et `InMemoryCuratedListsStore` ; le magasin tient les bornes, comptant et
  écrivant d'un seul geste : `add()`, `addEntry()` et `addCollaborator()` refusent ce qui dépasserait une borne,
  `addEntry()` un élément déjà sur la liste, et `update()` n'écrit que la définition, gardant un collaborateur ajouté
  entre-temps.
- `Dbal\DbalCuratedListsStore`, le magasin sur Doctrine DBAL (suggéré) : quatre tables ajoutées par
  `configureSchema()`, une clé unique sur la liste et l'élément, des identifiants comparés octet par octet, les entrées
  et les collaborateurs ajoutés sous un verrou de la ligne de la liste, les listes d'un propriétaire créées sous un
  verrou de la ligne du propriétaire, dès la première ; testé sur SQLite, MySQL et PostgreSQL, avec deux connexions
  simultanées sur les serveurs.
- La documentation du stockage, `doc/storage.md`.
- `Identifier`, les vérifications des membres et des identifiants de liste et d'entrée.
- Les événements `ListCreated`, `ListUpdated`, `ListDeleted`, `CollaboratorAdded`, `CollaboratorRemoved`,
  `EntryAdded`, `EntryUpdated` et `EntryRemoved`, aux seuls identifiants.
- Les exceptions `InvalidCuratedList`, `ListNotFound`, `EntryNotFound`, `ListLimitReached` et `ContributionRefused`,
  sous `Exception\CuratedListsExceptionInterface`.
- Les cibles de fuzz `curated-list-definition` et `curated-markdown-export`, et le banc `CuratedListsBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
