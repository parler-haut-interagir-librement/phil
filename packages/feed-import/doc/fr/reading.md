<!-- phil-dev source-sha256=0d81db5f7288ead1db8a5c1d9c807d713a8539011c4d634c6ca897188f55fb01 -->
# Lire des fils

`Feed\FeedReader::read(string $xml, ?Url $base = null): Feed` lit un fil écrit par n'importe qui. `$base` est l'adresse
d'où le fil a été lu, après ses redirections : les adresses relatives sont résolues par rapport à elle.

## Formats

| Format | Reconnu par | Entrées |
|---|---|---|
| RSS 2.0, et RSS 0.91 et 0.92 | une racine `rss` sans espace de noms, qui contient un `channel` | les éléments `item` du `channel` |
| RSS 1.0, et RSS 0.90 | une racine `rdf:RDF` qui contient un `channel` de l'espace de noms de RSS 1.0 ou 0.90 | les éléments `item` à côté du `channel` |
| Atom 1.0 | une racine `feed` de l'espace de noms d'Atom | ses éléments `entry` |

Chaque élément est trouvé par son espace de noms et son nom local, quel que soit le préfixe que le fil lui donne. Un
élément d'un autre espace de noms ne tient jamais lieu de l'un d'eux.

## Ce qui est refusé

Le fil entier est refusé, par une `Exception\UnreadableFeed`, quand :

- il dépasse les octets des limites — vérifié avant toute analyse ; `tooLarge` vaut alors vrai ;
- il déclare une entité (`<!ENTITY`) ou un type de document interne (`<!DOCTYPE … [`) : une entité n'est jamais
  développée, si bien que ni une expansion exponentielle ni un fichier externe ne peuvent entrer ; un type de document
  sans sous-ensemble interne, comme en ont les fils RSS 0.91, est lu, et sa DTD n'est jamais chargée ;
- il est vide ou n'est pas du XML bien formé ; le message donne l'erreur de l'analyseur ;
- sa racine n'est aucune des trois ci-dessus.

Le réseau n'est jamais lu pendant l'analyse : l'analyseur tourne avec `LIBXML_NONET`, et les erreurs de libxml sont
laissées comme l'appelant les avait.

## Ce que donne une entrée

| `FeedEntry` | RSS 2.0 | RSS 1.0 | Atom |
|---|---|---|---|
| `id` | `guid` | `rdf:about` | `id` |
| `link` | `link`, sinon un `guid` qui est un permalien, sinon un `link` d'Atom | `link` | le lien `alternate`, un lien HTML d'abord |
| `title` | `title`, en texte | `title`, en texte | `title`, en texte |
| `summary` | `description`, en HTML | `description`, en HTML | `summary`, en HTML |
| `content` | `content:encoded`, en HTML | `content:encoded`, en HTML | `content`, sauf s'il a un `src` |
| `authors` | `author`, `dc:creator` | `dc:creator` | les noms des `author` de l'entrée, sinon ceux du fil |
| `published` | `pubDate`, sinon `dc:date` | `dc:date` | `published` |
| `updated` | `atom:updated` | `atom:updated` | `updated` |
| `categories` | `category`, `dc:subject` | `category`, `dc:subject` | le `label` de chaque `category`, sinon son `term` |
| `enclosures` | `enclosure` | — | les liens `enclosure` |

- **Les textes** — titres, auteurs, catégories — sortent sur une ligne, leurs espaces réduits, coupés à `TITLE_CHARS`
  (300) ou `NAME_CHARS` (100) caractères ; un titre Atom de type `html` ou `xhtml` est ramené à son texte.
- **Le HTML** sort tel qu'il est écrit : une construction de texte Atom de type `text`, ou d'un autre type `text/…`, est
  échappée ; une de type `xhtml` est le balisage à l'intérieur de son `div`, sérialisé. Rien n'est purifié ici :
  l'importateur s'en charge.
- **Les adresses** sont résolues par rapport au `xml:base` de leur élément et de ses ancêtres, puis à `$base`. Un lien
  ou une pièce jointe qui n'est pas alors une adresse web publique, au sens de `phil/url`, est laissé de côté. Sans
  `$base`, une adresse qui reste relative est aussi laissée de côté, comme sous une base plus longue qu'une adresse ne
  peut l'être (`Url::MAX_LENGTH`).
- **Les dates** sont lues en UTC : RFC 3339 et le profil W3C d'ISO 8601, et RFC 822 avec ses écarts habituels — pas de
  nom de jour, une année à deux chiffres (`00` à `49` dans ce siècle), pas de seconde, un fuseau nommé ; un fuseau
  inconnu est lu comme UTC. Une date qu'aucune règle ne lit, ou qui n'existe pas, est null.
- **Les listes** gardent chaque valeur une fois, `MAX_LIST` (20) au plus ; les concentrateurs aussi. Seuls les liens
  Atom de la relation cherchée sont résolus, et pas plus qu'il n'en est gardé.
- Une pièce jointe garde son type de média et sa longueur déclarés seulement s'ils sont bien formés.

La clé d'une entrée, `key()`, la distingue des autres d'une lecture à l'autre : `id:` et son identifiant ; sinon
`link:` et son lien ; sinon `text:` et un condensé de son titre, de sa date et de ses textes. Une clé de plus de
255 octets est remplacée par le condensé de sa valeur. `fingerprint()` change quand son lien, son titre, son résumé, son
contenu ou sa date de mise à jour changent.

## Entrées laissées de côté

Une entrée sans identifiant, lien, titre ni texte est laissée de côté comme une `RejectedEntry` de raison `empty` ;
une dont le résumé ou le contenu dépasse les octets de contenu des limites, comme `too-large` : du HTML coupé n'importe
où serait cassé. Les deux gardent leur position dans le fil.

## Bornes

`Feed\ReaderLimits` :

| Borne | Par défaut | Plage |
|---|---|---|
| `bytes` — le fil entier | 2 Mio | 1 Kio à 16 Mio |
| `entries` — les entrées lues ; celles d'après ne sont pas lues et `Feed::$truncated` vaut vrai | 200 | 1 à 1 000 |
| `contentBytes` — le résumé ou le contenu d'une entrée | 512 Kio | 1 Kio à 2 Mio |

## Le fil lui-même

`Feed` donne son `format`, son `title`, son `link` — la page du site —, son `self` — l'adresse qu'il donne pour
lui-même —, ses `hubs` — les concentrateurs WebSub qu'il annonce —, et son `ttl`, le `ttl` de RSS en secondes quand
c'est un nombre entier de minutes sous le million.
