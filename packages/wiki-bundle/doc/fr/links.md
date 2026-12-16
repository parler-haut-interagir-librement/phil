<!-- phil-dev source-sha256=2319bb8a802729b86e381baca5e8e805f41159ae75986556ccf58947f2553845 -->
# Liens

## La syntaxe

| Écrit | Pointe vers |
|---|---|
| `[[Linear algebra]]` | La page dont le slug est celui du titre |
| `[[Linear algebra\|the algebra]]` | La même page, montrée comme « the algebra » |
| `[[Linear algebra#Proof]]` | Un intertitre de cette page |
| `[[Linear algebra#Proof\|the proof]]` | Le même intertitre, avec un libellé |

Un lien tient sur une ligne. Son titre suit les règles d'un titre ; un lien dont le titre les enfreint, ou ne laisse
aucun slug, reste du texte, et `[[#ancre]]` aussi. Les liens sont lus dans les champs de texte des blocs — les chaînes
sous `text`, `content`, `caption`, `title` et `message`, et les chaînes des listes — avec leurs références de caractères
décodées ; les blocs de `skipped_block_types` ne sont jamais lus. Au plus 500 liens sont lus dans une page.

## L'index

Les liens de la dernière révision sont indexés à chaque enregistrement, chaque cible une fois, la page elle-même
laissée de côté. Ils donnent :

```php
$wiki->backlinks($pageId, reader: 'member-42'); // the pages linking to it, by its slug or a former slug
$wiki->wanted('course-12');                     // titles linked to that no page holds, the most linked first
$wiki->orphans('course-12');                    // pages no link points to
```

Un rétrolien vers une page que le lecteur ne peut pas ouvrir ne prend jamais de place dans la liste. Un titre demandé
ne compte que les liens des pages que le lecteur peut ouvrir — des mille premières par identifiant —, si bien qu'un
titre écrit dans une page privée n'est jamais montré à un lecteur qui ne peut pas l'ouvrir.

## Suggestions pour un titre mal tapé

`suggest()` rend les pages dont le slug est à une ou deux modifications d'un titre qu'aucune page ne porte — une pour
un slug court —, les plus proches d'abord, parmi les 5 000 premiers slugs du wiki :

```php
$wiki->suggest('course-12', 'Linear algebar'); // [Linear algebra]
```

## Lier les titres

`TitleLinker` trouve les titres des autres pages dans le texte d'une page et les lie : des mots entiers, quelle que soit
leur casse, chaque titre une fois à sa première place, le titre le plus long d'abord quand deux se chevauchent, hors des
intertitres, du code, des liens et des liens `[[ ]]` déjà écrits. Une page que le texte lie déjà n'est pas proposée de
nouveau. La liaison porte sur la dernière révision, si bien qu'elle repasse sur une vieille page quand de nouvelles
pages s'écrivent. Seules les pages que le lecteur peut ouvrir sont proposées, et seules celles que le membre qui
applique peut ouvrir sont liées.

```php
$proposals = $linker->propose($pageId);                 // LinkProposal: block, slug, title, text
$linker->apply($pageId, 'member-42');                   // every proposal, as a new revision
$linker->apply($pageId, 'member-42', ['linear-algebra']); // only those chosen
```

Au plus 2 000 titres sont cherchés, par alternances de cent.

## Le rendu

`WikiLinkRenderer` change les liens `[[ ]]` d'un HTML rendu en ancres, en lisant l'existence de toutes les cibles en
une requête :

```php
$html = $renderer->render($ujo->toHtml($revision->content()), 'course-12');
```

```html
<a class="wiki-link" href="/wiki/course-12/linear-algebra">Linear algebra</a>
<a class="wiki-link is-wanted" href="/wiki/course-12/new?title=Proofs" rel="nofollow">Proofs</a>
```

Le libellé est échappé de nouveau ; les liens dans les balises, les ancres, le code et le texte préformaté restent tels
qu'écrits. Les adresses viennent de `routes` ou du `PageUrlsInterface` de l'application. Le rendu distingue une page
qui existe d'une page qui n'existe pas, quel que soit le lecteur : un wiki dont la politique cache des pages rend leurs
liens comme l'application le choisit.
