<!-- phil-dev source-sha256=4b96d93c5bedb7fb46a87df26f5c7737fdb802540c880642cd58598e5cf0c6cc -->
# Suggérer et relire

## Cibles

Une suggestion change une **cible** : un sujet de l'application, sur le motif de `phil/reputation` — `answer:42`,
`wiki/page/7`, de 1 à 191 lettres, chiffres, `.`, `_`, `:`, `/` ou `-`, commençant par une lettre ou un chiffre — et,
quand elle change un bloc d'un document UJO plutôt que le contenu entier, l'identifiant de ce bloc, de 1 à 64 lettres,
chiffres, `_` ou `-`. La librairie ne lit jamais le document : l'application passe le texte du contenu, ou du bloc.

```php
Target::of('answer:42');           // the whole answer
Target::of('wiki/page/7', 'intro'); // the block "intro" of the page
```

## Suggérer

```php
$suggestion = $edits->submit($member, $target, $textSeen, $textProposed, 'Fixed the dates', Tokenizer::Words);
```

La suggestion garde le texte que l'auteur a vu — la **base** —, le texte proposé, le **découpage** de `phil/text-diff`
qui sert à comparer les deux — les mots par défaut, ou les lignes, les paragraphes, le HTML — et un **résumé**,
obligatoire : de 1 à 500 caractères imprimables, pas seulement des espaces, où `\r\n` et `\r` sont lus `\n`. Son
identifiant est un ULID : les identifiants se trient dans l'ordre où les suggestions ont été faites.

`submit()` refuse, dans cet ordre : une valeur hors de ses bornes, un texte proposé qui est la base
(`InvalidSuggestion`), un membre que la politique ne laisse pas suggérer (`SuggestionRefused`), et une cible, ou un
membre, qui a déjà trop de suggestions en attente (`LimitReached`).

## Relire : la fusion à trois

```php
$review = $edits->review($suggestion->id, $currentText);
```

La relecture lit la suggestion contre le contenu tel qu'il est maintenant. La base est comparée au texte proposé et au
texte actuel ; chaque changement de la suggestion est un `SuggestedChange` — ce qu'il retire, ce qu'il met, son genre —
et **s'applique** quand le contenu a laissé sa place tranquille :

- il ne partage aucun jeton de la base avec un changement fait au contenu depuis ;
- quand l'un des deux est une insertion, il ne touche pas l'autre, bord compris : une insertion juste avant ou juste
  après un changement fait depuis ne pourrait être placée qu'au jugé ;
- deux remplacements côte à côte s'appliquent.

Un changement qui ne s'applique pas est **périmé**. Un changement que le contenu a déjà fait de la même façon est
périmé aussi : la personne qui relit voit qu'il ne reste rien à faire. Un changement applicable porte sa place dans le
texte actuel, lue des jetons gardés des deux côtés : `start` et `end` en caractères, pour un écran, et `byteStart` et
`byteEnd` en octets, pour `substr()`.

`isOutdated()` dit si le contenu a changé depuis que l'auteur l'a vu, `isStale()` si un changement ne s'applique plus,
`applicable()` et `stale()` les listent. `merged()` donne le texte actuel avec chaque changement fait, ou seulement
ceux listés :

```php
$review->merged();       // every change, or ChangeNotApplicable
$review->merged([0, 2]); // the changes 0 and 2 only
```

Quand la base est le texte actuel, la seconde comparaison est épargnée.

## Accepter

```php
$acceptance = $edits->accept($suggestion->id, $reviewer, $currentText);         // whole
$acceptance = $edits->accept($suggestion->id, $reviewer, $currentText, [0, 2]); // change by change
```

L'acceptation donne `text`, le texte que devient le contenu, `changes`, les index faits, `whole`, et `coauthor()`,
l'auteur à créditer sur la révision. La suggestion devient `Accepted`, ou `PartlyAccepted` quand des changements ont
été laissés de côté. Un changement demandé qui ne s'applique plus lève `ChangeNotApplicable`, qui les nomme, et la
suggestion reste en attente : l'accepter en entier sur un contenu qui a bougé là où elle change n'est jamais silencieux.

**La librairie n'écrit jamais le contenu** : l'application enregistre la révision avec le texte et le coauteur, comme
le décrit [Intégrer](integrating.md).

## Refuser et retirer

```php
$edits->reject($suggestion->id, $reviewer, 'Not sourced; see the talk page.');
$edits->withdraw($suggestion->id, $author);
```

Un refus porte une raison, de 1 à 500 caractères imprimables. Accepter et refuser sont refusés, dans cet ordre, à
l'**auteur** de la suggestion — un membre ne relit jamais la sienne —, sur une suggestion **déjà décidée**, et au
membre que la **politique** ne laisse pas relire ; `SuggestionRefused::$reason` dit lequel (`own`, `decided`,
`policy`). Seul l'auteur retire, et seulement une suggestion qui attend (`not_author`, `decided`).

## La file de relecture

```php
$queue = $edits->queueOf($reviewer, 50);
```

Les suggestions en attente qu'un membre peut relire, les plus anciennes d'abord, de 1 à 200 : le magasin est lu par
pages de 200 et filtré par la politique, et les suggestions du membre lui-même sont toujours laissées de côté.

## Bornes

| Borne | Par défaut |
|---|---|
| Le texte de base, proposé ou actuel | 64 Kio |
| Les suggestions en attente pour une cible | 20 |
| Les suggestions en attente d'un membre | 50 |
| Les modifications qu'une comparaison cherche, le reste donné ensuite comme réécrit en entier | 1 000 |
| Une page de la file | 1 à 200 |

`Limits` change les quatre premières.

## Effacer un membre

```php
$edits->erase($member);
```

Les suggestions du membre en attente, refusées ou retirées sont supprimées ; ses suggestions acceptées sont gardées,
puisque leur texte est dans le contenu, sans son nom ; son nom est retiré des suggestions qu'il a relues. `erase()` dit
combien de suggestions ont changé.

## Événements

Avec un répartiteur PSR-14, `SuggestionSubmitted`, `SuggestionAccepted` (avec `whole` et le coauteur),
`SuggestionRejected` et `SuggestionWithdrawn` sont répartis une fois le changement enregistré par le magasin. Ils ne
portent que des identifiants : les textes, le résumé et la raison restent dans le magasin.
