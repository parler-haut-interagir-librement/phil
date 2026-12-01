<!-- phil-dev source-sha256=90477eb08ad21e0196a5c00a13b49229692b69b9fe7be8d095b50f4ea2f176eb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/feed-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les fils lisent leur chaîne de
  requête avec `#[MapQueryString]` et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- Un fil lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : `?page=1` et une valeur
  qui n'est pas un nombre entier (`?page=abc`, `?page=0`, `?page[]=2`) servent la première page au lieu de répondre 404,
  une page au-dessus de 1 000 se lit comme la 1 000e, et une page après la dernière répond toujours 404.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `FeedSource`, le port d'un fil : un nom, un canal lu sans les entrées, les entrées d'une page — au plus la limite, les
  plus récentes d'abord, une de plus signifiant une page plus ancienne — et les pages de `phil/publishing` qu'il liste.
- Les objets-valeurs d'un fil — `Channel`, `FeedItem`, `Author`, `Category`, `Attachment`, `FeedQuery`, `FeedPage`,
  `Feed`, `FeedLinks` — vérifiés à leur construction : UTF-8, textes bornés, un IRI absolu comme identifiant, langues
  BCP 47, 500 entrées au plus ; `InvalidFeed` sinon.
- Des rédacteurs Atom (RFC 4287), RSS 2.0 et JSON Feed 1.1 à partir du même fil, le XML par `XMLWriter` : le contenu
  HTML échappé, les dates en UTC — RFC 3339, RFC 822 pour RSS —, les pièces jointes, les catégories, les auteurs, les
  liens self et hub, les pages de la RFC 5005, et les caractères que le XML ne peut pas contenir retirés.
- `/feeds/{name}.{format}` et `?page=` : le type de média de chaque format, `X-Content-Type-Options: nosniff`, un `ETag`
  tiré de l'empreinte du fil, le dernier changement comme `Last-Modified`, une `304` avant que le fil soit écrit, les
  en-têtes de cache fixés par `phil_feed.cache`, et une `404` pour un fil, un format ou une page inconnus.
- `phil_feed_links()`, les `<link rel="alternate">` des fils d'une page, par nom et par format.
- Les annonces WebSub : sur `PagePublished` et `PageRetired`, un `AnnounceFeedUpdate` qui nomme le fil seul ; son
  handler avise chaque hub configuré par `phil/safe-http`, refuse pour de bon un hub privé et rend les autres échecs à
  Messenger. Désactivées sans hub.
- Les fils de contenus de `phil/content-bundle` sous `phil_feed.content` : les contenus publiés et indexables d'une
  sorte dans une locale, nommés par leur adresse ou par une URI `tag:`.
- La configuration `phil_feed` : `limit`, `formats`, `allow_localhost`, `cache`, `websub`, `content`.
- Une recette Flex dans `recipe/0.1`, une cible de fuzzing des rédacteurs, et la documentation dans `doc/`, un fichier
  par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
