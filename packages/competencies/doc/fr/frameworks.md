<!-- phil-dev source-sha256=26563abd90c1efcbb9667d9b70675b1f2469feb194f6aaac4146597b91d83796 -->
# Référentiels

Un `Framework` contient un arbre de valeurs `Competency`, les valeurs `Association` qui les relient et le `Scale` sur
lequel elles sont évaluées. C'est une valeur : une nouvelle version d'un référentiel est un autre `Framework` du même
identifiant, et ses compétences gardent leurs identifiants, de sorte que les évaluations et les plans faits sur une
version antérieure les nomment encore.

## Compétences et arbre

```php
new Competency(
    id: 'search',                         // stable identifier: 255 bytes at most, no control character
    name: 'Search for information',       // 4 000 bytes at most
    parentId: 'info',                     // null for a root
    code: '1.2',                          // what people read, 64 bytes at most
    description: 'Uses search engines…',  // 20 000 bytes at most
    uri: Url::fromString('https://frameworks.example/c/search'),
    rule: AggregationRule::atLeast(2),    // all children by default
);
```

Les compétences se donnent dans n'importe quel ordre : un enfant peut précéder son parent. Les sœurs gardent l'ordre
dans lequel on les donne. Le référentiel les lit en commençant par les parents : `competencies()` donne chaque racine
suivie de ses descendants, `roots()`, `children()`, `parent()`, `ancestors()` et `depth()` parcourent l'arbre, et
`get()` et `has()` trouvent une compétence par son identifiant. Une compétence que le référentiel ne contient pas est
refusée avec `UnknownCompetency`.

Un référentiel contient au plus 10 000 compétences, sur 32 niveaux de profondeur. `InvalidFramework` refuse une
compétence donnée deux fois, un parent absent du référentiel, une compétence qui est sa propre ancêtre, un arbre de plus
de 32 niveaux, et un identifiant ou un titre vide.

## Associations

```php
new Association('browse', AssociationType::Precedes, 'search');
```

Une association relie une origine à une destination en marge de l'arbre, avec les noms que CASE donne à ces liens :
`isRelatedTo`, `precedes`, `isPeerOf`, `isPartOf`, `exactMatchOf` et `replacedBy`. Les deux extrémités sont des
compétences du référentiel, jamais la même, et une association se donne une seule fois. `associationsOf($id)` donne les
associations d'une compétence, comme origine ou comme destination, d'un type ou de tous. Un référentiel contient au plus
50 000 associations.

## Échelles

Un `Scale` contient de 2 à 20 valeurs `ScaleLevel`, du plus bas au plus haut, chacune avec un code, un nom et une
indication de maîtrise. Les niveaux de maîtrise sont les plus hauts : un niveau non maîtrisé au-dessus d'un niveau
maîtrisé est refusé, et une échelle a au moins un niveau de maîtrise. `Scale::binary()` donne `not-yet` et
`proficient`.

`rankOf()` donne la position d'un niveau, `reaches($level, $required)` dit si un niveau est le niveau requis ou un
niveau plus haut, et `firstProficient()` donne le plus bas niveau de maîtrise.

## Règles d'agrégation

| Règle | Écrite | Une compétence qui a des enfants est maîtrisée quand |
|---|---|---|
| `AggregationRule::all()` | `all` | chaque enfant est maîtrisé (la valeur par défaut) |
| `AggregationRule::atLeast(2)` | `at-least:2` | au moins ce nombre d'enfants sont maîtrisés |
| `AggregationRule::manual()` | `manual` | jamais par ses enfants : seule une évaluation d'elle compte |

Une compétence sans enfants n'est maîtrisée que par une évaluation d'elle, quelle que soit sa règle. Une règle
`at-least:N` avec moins de N enfants est refusée à la construction du référentiel : elle ne pourrait jamais être
satisfaite.

## Origine

`Origin::Local` marque un référentiel écrit dans l'application, `Origin::Case` un référentiel lu depuis un paquet CASE ;
les alignements Open Badges les distinguent.
