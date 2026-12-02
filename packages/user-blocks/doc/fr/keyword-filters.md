<!-- phil-dev source-sha256=ed9af4b5b260482efcd66730021fae02a8286853c631d9f50eb5ea40c64f5aee -->
# Filtres de mots-clés

Un filtre de mots-clés est la liste personnelle de mots ou d'expressions qu'un membre veut garder hors de son chemin :
un titre, 1 à 30 mots-clés, les contextes où il s'applique, son action, et sa durée. Un membre garde au plus
50 filtres.

## Mots-clés

Un mot-clé compte de 1 à 64 caractères UTF-8 imprimables, comparés sans égard à la casse ; ses suites d'espaces sont
lues comme une seule espace, et correspondent à n'importe quelle suite d'espaces, saut de ligne compris. Un mot-clé est
nommé une seule fois dans un filtre, quelle que soit sa casse.

- **Un mot entier** — la valeur par défaut — correspond seulement entre des caractères qui ne sont ni lettres, ni
  chiffres, ni `_` : `cat` correspond à « a cat » et à « CAT! », pas à « category » ni à « bobcat ».
- **N'importe où** correspond à l'intérieur des mots : `spoil` correspond à « spoilers ».

Les accents comptent : `élan` ne correspond pas à « elan ». Nommez chaque graphie que le filtre doit attraper.

## Contextes et actions

| Contexte | Où |
|---|---|
| `feed` | Les fils et les listes du membre |
| `discussion` | Les fils de discussion, les commentaires et les réponses |
| `notifications` | Les notifications du membre |
| `messages` | Ses messages directs |
| `profiles` | Les profils qu'il visite |

Un filtre d'**avertissement** montre le contenu derrière un avertissement qui nomme le filtre ; un filtre **masquant**
le masque. Dans les notifications, un filtre masquant évite au membre d'être averti ; un filtre d'avertissement ne le
fait pas.

## Expiration

Un filtre dure pour de bon, ou de 5 minutes à environ 10 ans à partir de son enregistrement. Mettre à jour un filtre
qui expire recompte sa durée de vie à partir de la mise à jour.

## Le format

`FilterDefinition::fromArray()` lit un filtre depuis un formulaire, une requête d'API ou une importation, strictement :
une clé inconnue, une valeur du mauvais type ou hors de ses bornes est refusée avec `InvalidUserBlock`. `toArray()`
redonne la même forme.

```json
{
    "title": "Spoilers",
    "keywords": ["season finale", {"keyword": "spoil", "whole_word": false}],
    "contexts": ["feed", "notifications"],
    "action": "hide",
    "expires_in": 604800
}
```

| Clé | Valeur |
|---|---|
| `title` | 1 à 100 caractères, sans caractères de contrôle ; montré dans les avertissements |
| `keywords` | Une liste de 1 à 30 mots-clés : une chaîne, un mot entier, ou `{keyword, whole_word}` |
| `contexts` | Une liste des contextes ci-dessus, au moins un |
| `action` | `warn` (la valeur par défaut) ou `hide` |
| `expires_in` | Des secondes, de 300 à 315 360 000, ou `null` pour de bon (la valeur par défaut) |

## Enregistrer

```php
$filter = $blocks->addFilter('ada', FilterDefinition::fromArray($request->toArray()));
$blocks->updateFilter('ada', $filter->id, $definition);
$blocks->removeFilter('ada', $filter->id);
$blocks->filtersOf('ada');      // the active ones, in the order they were first saved
```

L'identifiant d'un filtre est un ULID. Un membre n'atteint que ses propres filtres : mettre à jour le filtre d'un autre
membre est refusé comme s'il n'existait pas.

## Coût

Les mots-clés d'un filtre sont compilés en une seule expression régulière quand le filtre est construit, à partir de
mots-clés guillemetés seulement : rien de ce qu'un membre tape n'est lu comme un motif. Juger un élément de contenu
coûte une comparaison par filtre de son contexte, sur un texte de 1 Mio au plus.
