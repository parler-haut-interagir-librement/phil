<!-- phil-dev source-sha256=8b5bebce57c7447e63babe9379d55e1fc470fedfa103e713544bbea319ca4917 -->
# vCards

## Lire une fiche

`VCardReader::read()` lit une vCard, 3.0 ou 4.0 (RFC 6350), en `VCardReading` :

```php
$reading = VCardReader::read($remote->vcard);

$reading->card;     // ContactCard
$reading->kept;     // list<string>: the lines the card does not map, as written
$reading->notices;  // list<string>: what was read without being kept
$reading->groups;   // array<string, string>: the group of each line that had one
```

| vCard | Fiche |
|---|---|
| `FN` | `name` |
| `N`, avec son `LANGUAGE` | `structuredName` : nom de famille, prénom, autres prénoms, titre de civilité, et les suffixes comme titre honorifique ; et, des sixième et septième composantes de la RFC 9554, le second nom de famille et la génération |
| `ORG` d'une seule composante | `organization` |
| `TITLE` | `title` |
| `EMAIL` | `emails` |
| `TEL`, un numéro avec son indicatif de pays, en texte ou en adresse `tel:` | `phones`, le rôle du premier type qui en nomme un, `TYPE=cell,voice` comme `TYPE="cell,voice"` : `cell`, `fax`, `text`, `pager`, sinon la voix |

Une particule, `de` dans `de Gaulle`, est lue comme une partie du nom de famille : une vCard n'a pas de place à elle pour
une particule.

Beaucoup de fiches ont des numéros sans indicatif de pays. Donnez le pays où ils sont écrits, et ils entrent dans la
fiche ; réécrits, ils portent leur indicatif :

```php
$reading = VCardReader::read($remote->vcard, 'CA');   // TEL:514 555-0123 is +1 514 555 0123
```

Un numéro que le plan de ce pays ne connaît pas, `555-0123`, est toujours gardé tel quel. Un pays sans plan de
numérotation lance l'`InvalidPhoneNumber` de `phil/phone` avant toute lecture.

Une fiche de `KIND:org`, où que soit cette ligne, est celle d'un organisme : `FN`, sinon `ORG`, est son `organization`,
et `name` reste vide, si bien qu'elle est réécrite avec `KIND:org`. Un `ORG` différent de `FN`, et un `N`, qui nommerait
une personne, sont gardés tels quels, avec une notice. Une fiche qui n'a ni `FN` ni `ORG` d'une seule composante est lue
comme une autre.

## Ce qui est gardé tel quel

Toute autre ligne — `UID`, `BDAY`, `PHOTO`, `ADR`, `URL`, `IMPP`, `NOTE`, `CATEGORIES`, une propriété d'un éditeur —
est gardée dans `kept` telle qu'elle a été écrite, dépliée : ses deux-points, ses échappements et ses paramètres sont
intacts, et un anniversaire sans année, `BDAY:--0415`, le reste.

Une ligne reprise dont la fiche refuse la valeur est gardée aussi, et une notice le dit : une adresse courriel qui
n'en est pas une, un numéro sans son indicatif de pays quand aucun pays n'est donné, une organisation avec des unités, un second `N`. Les paramètres
d'une ligne reprise que la fiche ne porte pas, `TYPE=work` ou `PREF=1`, ne sont pas gardés, et une notice le dit aussi.

Le nom d'une propriété se termine à son premier deux-points hors d'un paramètre entre guillemets : dans
`X-LINK;LABEL="a:b":https://example.com`, la valeur est `https://example.com`, et ses propres deux-points sont gardés.

## Réécrire une fiche

`VCardReading::toVCard()` écrit la fiche comme le fait `VCard` de `phil/contact`, en vCard 4.0, puis les lignes
gardées, pliées à 75 octets, avant `END:VCARD`. Avec une fiche que l'application a changée depuis, il écrit celle-là
avec les mêmes lignes gardées :

```php
$vcard = $reading->toVCard($changedCard);
$client->save($book, $remote->href, $vcard, $remote->etag);
```

Le groupe d'une ligne, `item1.` dans `item1.EMAIL`, est réécrit tant que la fiche a encore cette adresse ou ce numéro :
le libellé qu'une personne lui a donné, `item1.X-ABLabel:Maman`, le désigne par ce groupe. Celui que l'application a
changé est écrit sans groupe, et son libellé reste parmi les lignes gardées. Rangez `groups` avec `kept`, et rendez les
deux à `VCardReading`.

Relue, la fiche écrite donne les mêmes lignes gardées. Une ligne gardée d'une vCard 3.0 est écrite telle quelle, dans
une fiche 4.0 : les serveurs l'acceptent, les formats partageant ces propriétés.

## Ce qui est refusé

`read()` lance `UnreadableVCard` pour un texte de plus de 1 Mio ou de plus de 5 000 lignes, un texte qui n'est pas en
UTF-8, tout ce qui n'est pas une seule fiche de `BEGIN:VCARD` à `END:VCARD`, une ligne sans valeur, et une fiche que
`phil/contact` refuse en entier, comme un nom plus long qu'il ne le permet.
