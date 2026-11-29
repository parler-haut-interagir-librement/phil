<!-- phil-dev source-sha256=9c382f5bd2cffeb09f455bc1b77c5fbc7671bcd64bf0e746f12fc9f023825ef8 -->
# Motifs

Le motif d'une entrée se lit comme des mots, par défaut, ou comme une expression régulière.

## Mots et expressions

Un motif de mots est un mot ou une expression d'au plus huit mots, comparés entiers, une fois le motif et le texte
repliés de la même façon ([Évasion](evasion.md)).

- **Mots entiers** : `ass` correspond à `ass`, `Ass` et `@ss`, jamais à `class`, `assassin` ni `passing`.
- **Expressions** : `free crypto` correspond aux deux mots de suite, quoi qu'il les sépare (espaces, sauts de ligne,
  ponctuation) : `free -- crypto!` correspond.
- **Jokers** : `*` remplace n'importe quelles lettres à l'intérieur d'un mot, aucune comprise. `*spam*` correspond à
  `spam`, `spammers` et `antispam` ; `spoil*` correspond à `spoiler` et `spoilers`. Un mot compte au plus quatre
  étoiles.
- **N'importe quel mot** : un `*` seul remplace n'importe quel mot d'une expression : `kill * now` correspond à
  `kill them now`.

Un mot du texte est une suite de lettres, de chiffres et de marques combinantes. `@` et `$` peuvent commencer un mot, et
`@`, `$` et `!` peuvent joindre deux suites, de sorte que `$hit`, `@ss` et `sh!t` restent un seul mot tandis que
`hello!` se termine avant son `!`. Les caractères de format invisibles, comme une espace de largeur nulle ou un trait
d'union conditionnel, restent à l'intérieur du mot qu'ils coupent. Les autres caractères séparent les mots, si bien que
`f*ck` tapé dans une publication est les deux mots `f` et `ck`.

Une correspondance d'une entrée de mots couvre des mots entiers, de la première lettre de son premier mot à la dernière
lettre de son dernier : un `*spam*` censuré masque tout `spammers`.

Un motif compte de 1 à 200 caractères, au moins une lettre ou un chiffre en plus de ses étoiles, et aucun caractère de
contrôle ni de format. Les espaces qui l'entourent sont écartées.

### Les écritures sans espaces

Les mots sont des suites de lettres : un texte dans une écriture sans espaces entre les mots (chinois, japonais, thaï)
est donc un long mot par suite. Surveillez ces mots avec des jokers, `*词*`, ou avec une expression régulière.

## Expressions régulières

Une entrée de type `PatternKind::Regex` est une expression PCRE écrite sans délimiteurs ni indicateurs, de 1 à 500
octets. Elle est comparée au texte tel que tapé, sans repliement, en mode Unicode, et sans égard à la casse sauf si
l'entrée est sensible à la casse. Les options en ligne comme `(?-i)` fonctionnent comme d'habitude.

```php
new WatchedWord('phone', '\b\d{3}[-. ]\d{4}\b', Action::Hold, null, PatternKind::Regex);
```

Une expression est vérifiée à la construction de l'entrée : celle qui ne compile pas est refusée avec le message de
PCRE, et celle qui correspond à un texte vide est refusée, puisqu'elle correspondrait partout. Les correspondances
vides à l'intérieur d'un texte (une anticipation seule) sont ignorées.

PCRE arrête une expression qui revient trop longtemps en arrière, comme `(a+)+$` devant une longue suite de `a`. Quand
cela arrive pendant un balayage, l'entrée est listée dans `ScanResult::$failed` et le texte est retenu pour un
modérateur, sauf si une entrée de blocage a correspondu : un texte conçu pour épuiser une expression ne passe jamais.

## Casse

Une entrée de mots ignore la casse par défaut. Une entrée sensible à la casse compare le mot tel que tapé, dans sa forme
Unicode composée et sans ses caractères de format invisibles, sans autre repliement : `NASA` sensible à la casse
correspond à `NASA` seulement, pas à `nasa` ni à `N4SA`.

## Mots permis

Le deuxième argument de `WatchList` liste les mots et les expressions permis, écrits comme des motifs de mots. Une
correspondance entièrement située à l'intérieur d'un mot ou d'une expression permis est écartée, quelle que soit
l'entrée qui l'a produite :

```php
new WatchList([new WatchedWord('c', '*cunt*', Action::Censor)], allowed: ['scunthorpe']);
```

La correspondance par mots entiers garde déjà la plupart des entrées hors des mots plus longs ; les mots permis servent
aux jokers et aux expressions régulières, les cas où un mot innocent en contient un surveillé. Une correspondance qui
dépasse le bord d'un mot permis reste.
