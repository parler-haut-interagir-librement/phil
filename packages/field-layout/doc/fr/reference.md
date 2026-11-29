<!-- phil-dev source-sha256=30dd703ef3f45bad937affdeec8d9ffb19b998c6b4a7ccd75b7c5c70b5fe4beb -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `FieldLayout` | Une mise en page : ses onglets, ses variables de contexte, ses emplacements par poignée, ses règles pour le navigateur, sa définition et sa vérification des types. |
| `Tab` | Un onglet : son nom, son libellé, ses emplacements et leurs rangées de quatre quarts. |
| `Placement` | Un champ placé dans un onglet : sa poignée, sa largeur, ses textes, ses conditions et s'il est toujours sauvegardé. |
| `Width` | La largeur d'un emplacement en quarts : `Quarter`, `Half`, `ThreeQuarters`, `Full`. |
| `FieldSet` | Des emplacements importés dans des onglets sous un préfixe. |
| `ArrayLayoutReader` | Lit une mise en page à partir de sa définition en tableaux, strictement et avec des bornes. |
| `AttributeLayoutReader` | Lit la mise en page qu'une classe déclare par des attributs. |
| `Attribute\LayoutTab` | Déclare un onglet de la mise en page d'une classe. |
| `Attribute\Place` | Place le champ d'une propriété dans un onglet de la mise en page de sa classe. |
| `LayoutJudge` | Décide d'une soumission sur le serveur. |
| `Decision` | L'état de chaque emplacement, les poignées à valider et les valeurs à écrire. |
| `PlacementState` | Ce qu'un emplacement est pour une soumission : `Editable`, `ReadOnly`, `Hidden`. |
| `Exception\FieldLayoutExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidLayout` | Une mise en page que le paquet refuse de construire, avec son emplacement nommé. |
