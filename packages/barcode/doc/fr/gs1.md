<!-- phil-dev source-sha256=52213955529fe1c39e30a16f35f3a3615029e98133919a17938a755f61f75cb4 -->
# GS1

## Éléments et identifiants d'application

Un élément GS1 est un identifiant d'application et sa valeur : `(01)` et un GTIN, `(17)` et une date de péremption,
`(10)` et un lot. `Gs1\Element` vérifie la valeur contre le format de son identifiant, d'après la table de
`Gs1\ApplicationIdentifiers` :

- sa longueur, fixe ou jusqu'à un maximum ;
- ses caractères : des chiffres, ou les 82 caractères que GS1 permet — chiffres, lettres de l'ASCII et
  `!"%&'()*+,-./:;<=>?_` ;
- les chiffres de tête d'une valeur faite d'un nombre et d'un texte, comme la devise de `(391n)` ou le pays de `(421)` ;
- le chiffre de contrôle GS1 des clés qui en portent un — SSCC, GTIN, GLN, GSIN, GSRN, et la clé de tête d'un GDTI,
  d'un GRAI ou d'un ITIP ;
- les dates, `AAMMJJ`, un jour `00` valant le dernier du mois, et la date et l'heure de `(7003)`.

La table contient les identifiants des articles commerciaux, des unités logistiques, des lots et des dates, des
mesures, des montants et des prix, des emplacements, et les identifiants internes de l'entreprise 90 à 99. GS1 les
attribue de sorte qu'aucun n'en commence un autre : un lecteur trouve l'identifiant d'un élément par ses deux, trois ou
quatre premiers chiffres. `Element::decimal()` écrit la valeur d'une mesure, d'un montant ou d'un prix avec sa virgule
décimale, que donne le dernier chiffre de l'identifiant : `(3103)001250` vaut `1.250` kg, et `Element::currency()`
donne le code ISO 4217 de `(391n)` et de `(393n)`.

## Légendes et données

`Gs1\ElementString` contient les éléments d'un code, dans leur ordre, chaque identifiant une seule fois, 32 au plus,
sous l'une ou l'autre de leurs deux formes :

- la **légende** que les gens lisent sous les barres, `(01)09506000134352(17)261231(10)ABC123` : `fromHumanReadable()`
  et `humanReadable()`. Une valeur court jusqu'au prochain identifiant entre parenthèses que le paquet connaît ; un
  nombre entre parenthèses qu'il ne connaît pas reste dans la valeur ;
- les **données** qu'envoie un lecteur : `fromData()` et `data()`. FNC1, envoyé comme séparateur de groupe — l'octet
  0x1D — termine chaque élément de longueur variable que suit un autre ; un élément dont GS1 fixe la longueur par ses
  deux premiers chiffres, comme `(01)`, `(17)` ou `(3103)`, n'en exige aucun. Un identifiant de symbologie de tête
  comme `]C1` et un FNC1 de tête sont ignorés.

`parse()` lit l'une ou l'autre : un texte qui commence par `(` est une légende. Les deux sont limitées à 512 octets.

```php
use Phil\Barcode\Gs1\ElementString;

$elements = ElementString::fromHumanReadable('(01)09506000134352(10)LOT7(17)261231');
$elements->data();       // "0109506000134352" . "10LOT7\x1D17261231"
$elements->get('17');    // "261231"
$elements->gtin()?->value;
```

`ElementString::legendMatches()` vérifie une légende imprimée contre les données des barres : les mêmes éléments avec
les mêmes valeurs, dans n'importe quel ordre, de sorte qu'un lot déplacé de la fin vers le milieu concorde encore, et
qu'une légende qui dit un autre lot ne concorde pas.

`suspectedLostSeparators()` nomme les éléments de longueur variable qui ont peut-être avalé ceux d'après, leur FNC1
perdu en chemin — une douchette réglée pour taire le séparateur de groupe, des données tapées à la main : la fin de la
valeur se lit comme des éléments absents du code, et ce qui reste est encore une valeur de son identifiant. Il avertit
sans refuser : un lot `ABC17261231` est valide, et seule la personne qui l'a lu sait si une date limite s'y cache.

```php
$lost = ElementString::fromData('010950600013435210ABC17261231');

$lost->get('10');                       // "ABC17261231"
$lost->suspectedLostSeparators();       // ["10"] : montrer le code avant de s'en servir
```

## Liens numériques

Un lien numérique GS1 (*GS1 Digital Link*) porte des éléments GS1 dans une adresse Web que contient un code QR, à mesure
que les caisses passent aux codes à deux dimensions :

```text
https://id.gs1.org/01/09506000134352/10/LOT7?17=261231
```

`Gs1\DigitalLink::fromString()` le lit par phil/url, selon le standard URL du WHATWG : une adresse dont l'hôte est une
adresse IP, ou qui porte un nom d'utilisateur ou un mot de passe, est refusée. Le GTIN est la première paire de
segments du chemin ; ses qualificatifs — `22`, `10`, `21` — sont les paires suivantes ; les autres éléments sont des
clés numériques de la requête, et les autres clés sont propres à l'éditeur. Les segments propres à l'éditeur avant la
première clé primaire sont ignorés. Les noms de commodité `gtin`, `cpv`, `lot` et `ser` se lisent comme `01`, `22`,
`10` et `21`. Un GTIN de 8, 12 ou 13 chiffres est complété à quatorze. `DigitalLink::isDigitalLink()` dit si un texte se
lit comme un lien numérique.
