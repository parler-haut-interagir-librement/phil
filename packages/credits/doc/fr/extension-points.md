<!-- phil-dev source-sha256=9038d4ca191fae5bf98887fe72964567ff41a37e0cd68d1f99487873c072985c -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ajouter une langue | Construisez un `Terms` avec ses mots : chaque rôle, groupe, partie et recours à l'IA en exige un, sinon il lance `MissingTerms` |
| Changer un mot | Construisez aussi un `Terms` : son constructeur prend tous les mots |
| Ajouter un rôle | `Role::named()`, avec ses mots par langue et au besoin le code MARC le plus proche |
| Ajouter un groupe | `CreditGroup::of()`, avec son identifiant et son intertitre par langue |
| Changer qui compte comme créateur | Donnez aux exports une autre liste de `Relator` |
| Écrire une autre page | Lisez `Credits` : ses groupes, ses attributions et ses droits sont publics, et `Rights::text()` donne les mots |
| Ranger les crédits | Gardez `CreditsJson::encode()` dans une colonne JSON à côté de l'œuvre |
