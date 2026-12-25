<!-- phil-dev source-sha256=284371a148fb8ac75ddcdb0cd01b2a1af4ce9f9a35a62474b23f28fd4e9f0e39 -->
# Référence

Chaque type public du paquet, avec son rôle. Tous sont sous `Phil\Credits`.

| Type | Rôle |
|---|---|
| `Credits` | Les crédits d'une œuvre : groupes, œuvres utilisées, droits et déclaration ; `contributors()` nomme une fois chaque personne qui a un rôle |
| `CreditGroup` | Les crédits sous un intertitre, en ordre |
| `StandardGroup` | Les groupes habituels, dont `Terms` traduit les intertitres |
| `Credit` | Un contributeur, ses rôles et ce que couvre le crédit |
| `Contributor`, `ContributorKind` | Une personne ou une organisation, avec une forme de tri et une page |
| `CreditedContributor` | Un contributeur avec tous ses rôles dans l'œuvre |
| `Role` | Un rôle MARC, ou un rôle avec ses propres mots |
| `Relator` | Les rôles du vocabulaire MARC, par code |
| `Attribution` | L'œuvre d'une autre personne : sa mention, et ses droits à part |
| `Rights`, `RightsStatus` | Les conditions de réutilisation, et leur état |
| `License`, `CreativeCommons` | Une licence par son nom et son adresse ; les licences Creative Commons |
| `LocalizedText` | Un texte par langue |
| `Terms` | Les mots de la page et des exports dans une langue |
| `Export\HtmlCredits` | La page en HTML |
| `Export\EpubCredits`, `Export\EpubCreator` | Les créateurs et les contributeurs d'un EPUB |
| `Export\PdfCredits` | L'auteur d'un PDF |
| `Export\SchemaOrgCredits` | Les propriétés d'un `CreativeWork` de schema.org |
| `Format\CreditsJson` | La forme rangée |
| `Translation\TranslatorCredits` | Les traducteurs de `phil/translation-bundle`, en un groupe |
| `Exception\CreditsException` | Toutes les exceptions de la bibliothèque |
| `Exception\InvalidCredits` | Des crédits qui enfreignent une règle ; `path` et `reason` disent où et pourquoi |
| `Exception\MissingTerms` | Une langue sans termes, ou des termes auxquels des mots manquent |
| `Exception\UnknownEntry` | Un groupe ou une attribution que les crédits n'ont pas |
