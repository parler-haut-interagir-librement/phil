<!-- phil-dev source-sha256=e4cd9110061535ce7fa05a812a538affc007a4a7703046d10a91576d56d67483 -->
# Termes

Un terme est une `GlossaryEntry` gardée dans une portée, une `GlossaryScope` : une clé de glossaire et une locale. Un
site garde un glossaire par locale, et peut en garder plusieurs, comme `default` et `rules`.

```php
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

$entry = GlossaryEntry::create(
    slug: null,                         // derived from the label when null: "isbn"
    label: 'ISBN',                      // the spelling the glossary keeps
    definition: 'The identifier of a book.',
    forms: ['ISBNs'],                   // other spellings that link to the term
    discouraged: ['Isbn'],              // spellings corrected into the label
    expansion: 'International Standard Book Number',
    caseSensitive: false,
    autoLink: true,
    locale: 'en',                       // the locale the slug is derived in
);
```

## Ce que tient un terme

| Partie | Règle |
|---|---|
| Slug | L'ancre du terme sur la page du glossaire et sa clé dans sa portée : une lettre ASCII minuscule ou un chiffre, puis jusqu'à 99 lettres minuscules, chiffres ou `-`. Tiré du libellé, ses lettres ramenées à l'ASCII, s'il n'est pas donné : `Société d’État` donne `societe-d-etat`. |
| Libellé | La graphie que garde le glossaire, affichée sur la page et liée comme toute autre graphie. |
| Définition | Du texte brut, de 1 à 10 000 caractères. La page l'échappe, garde ses sauts de ligne et lie les autres termes qu'elle nomme. |
| Autres graphies | Synonymes, pluriels, sigles — jusqu'à 50. Une graphie répétée, ou le libellé répété, est gardée une fois. |
| Graphies à corriger | Jusqu'à 50, chacune comparée telle qu'écrite. Une graphie ne peut pas à la fois mener au terme et être corrigée. |
| Développement | Les mots d'un sigle, rendus comme `title` d'un `<abbr>`. |
| Casse | Si les graphies liées comparent leur casse : `NASA` est lié, `nasa` ne l'est pas. |
| Liaison automatique | Un terme qui ne se lie pas de lui-même paraît sur la page et n'est lié que par `glossary_term()`. |

Une graphie compte de 1 à 120 caractères, en UTF-8 valide, sans caractère de contrôle ni de mise en forme invisible ;
ses suites d'espaces deviennent une espace, et elle est composée (NFC). Enfreindre
une règle lève `InvalidTerm`, dont le message dit laquelle.

## Écrire les termes

`Phil\GlossaryBundle\Application\Terms` écrit les termes, puis fait oublier au glossaire la portée qu'il a changée :

```php
$term = $terms->define($scope, $entry);                 // defines the slug, or revises it
$term = $terms->revise($scope, 'isbn', $renamedEntry);   // may change the slug
$removed = $terms->remove($scope, 'isbn');               // false when there was none
```

Une portée tient jusqu'à 10 000 termes. Renommer un terme sur le slug d'un autre de sa portée est refusé.

L'entité est une entité Doctrine ordinaire : une page d'administration peut l'écrire par le gestionnaire d'entités,
comme `$term->revise($entry, $now)` puis `flush()`. Le bundle entend le changement et fait oublier la portée au
glossaire.

## Conflits

Deux termes qui partent de la même graphie se gênent : seul le premier par slug reçoit les liens. De même pour une
graphie qu'un terme corrige et dont un autre part. `Glossary::conflicts($scope)` les liste, et la commande aussi :

```sh
php bin/console phil:glossary:audit fr --glossary=rules
```

Elle affiche chaque graphie, le genre de conflit — `shared_spelling` ou `corrected_spelling_links` — et les slugs des
termes, et échoue s'il y en a un, pour une vérification avant un déploiement.
