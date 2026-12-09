<!-- phil-dev source-sha256=cbfb32565518b7fd2382e30bf439dab8aacdbd5f35ce5cdfc60e698a7c6e1b66 -->
# vCards

## Lire une fiche

`VCardReader::read()` lit une vCard, 3.0 ou 4.0 (RFC 6350), en `VCardReading` :

```php
$reading = VCardReader::read($remote->vcard);

$reading->card;     // ContactCard
$reading->kept;     // list<string>: the lines the card does not map, as written
$reading->notices;  // list<string>: what was read without being kept
```

| vCard | Fiche |
|---|---|
| `FN` | `name` |
| `N`, avec son `LANGUAGE` | `structuredName` : nom de famille, prénom, autres prénoms, titre de civilité, et les suffixes comme titre honorifique |
| `ORG` d'une seule composante | `organization` |
| `TITLE` | `title` |
| `EMAIL` | `emails` |
| `TEL`, un numéro avec son indicatif de pays, en texte ou en adresse `tel:` | `phones`, le rôle du premier type qui en nomme un, `TYPE=cell,voice` comme `TYPE="cell,voice"` : `cell`, `fax`, `text`, `pager`, sinon la voix |

## Ce qui est gardé tel quel

Toute autre ligne — `UID`, `BDAY`, `PHOTO`, `ADR`, `URL`, `IMPP`, `NOTE`, `CATEGORIES`, une propriété d'un éditeur —
est gardée dans `kept` telle qu'elle a été écrite, dépliée : ses deux-points, ses échappements et ses paramètres sont
intacts, et un anniversaire sans année, `BDAY:--0415`, le reste.

Une ligne reprise dont la fiche refuse la valeur est gardée aussi, et une notice le dit : une adresse courriel qui
n'en est pas une, un numéro sans son indicatif de pays, une organisation avec des unités, un second `N`. Les paramètres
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

Relue, la fiche écrite donne les mêmes lignes gardées. Une ligne gardée d'une vCard 3.0 est écrite telle quelle, dans
une fiche 4.0 : les serveurs l'acceptent, les formats partageant ces propriétés.

## Ce qui est refusé

`read()` lance `UnreadableVCard` pour un texte de plus de 1 Mio ou de plus de 5 000 lignes, un texte qui n'est pas en
UTF-8, tout ce qui n'est pas une seule fiche de `BEGIN:VCARD` à `END:VCARD`, une ligne sans valeur, et une fiche que
`phil/contact` refuse en entier, comme un nom plus long qu'il ne le permet.
