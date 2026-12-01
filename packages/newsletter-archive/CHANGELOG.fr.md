<!-- phil-dev source-sha256=480ef0ceca4ae393f64f89894552c5c2f83adb7793f7f29f5d908b55399be2f3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/newsletter-archive` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]` et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.
- L'archive lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une valeur qui n'est
  pas un nombre entier (`?page=abc`, `?page=0`, `?page=-3`) montre la première page, dont l'adresse canonique est celle
  de l'archive, au lieu de répondre 404 ; une page au-dessus de 1 000 se lit comme la 1 000e, et une page après la
  dernière répond toujours 404.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `PhilNewsletterArchiveBundle`, un bundle Symfony sur `phil/newsletter-bundle` 0.3 ou plus récent, et sa configuration
  : `enabled`, `connection`, `page_size`, `slugger` et `slug_max_length`.
- `ArchivedIssue` : la version web d'une campagne envoyée, son objet, son texte d'aperçu, sa liste, ses étiquettes et
  son slug, publiée, partagée par un lien, ou les deux ; `unpublish()` retire les deux. `Tag`, `ArchiveFilter`,
  `IssuePage`, le port `ArchiveRepository`, `NewsletterArchiveException` et `InvalidArchiveValue`.
- `Archive` : `publish()`, `unpublish()`, `share()`, `revokeLink()` et `retag()` ; seule une campagne envoyée est
  archivée, et seulement quand une personne responsable de la rédaction le dit, `NotArchivable` sinon. Un slug fait de
  l'objet par un générateur de slugs de `phil/slug`, distingué par `-2`, `-3`…, gardé une fois donné.
- Des liens par jetons opaques de 32 octets aléatoires, dont l'archive ne garde que le SHA-256 : `LinkTokens` ; partager
  de nouveau remplace le lien.
- `NeutralWebVersion`, derrière le port `WebVersionRenderer` : la version web rendue avec des données neutres à la place
  de celles de l'abonné, sans lien de désabonnement ni de préférences, jeton, lien suivi, pixel de suivi ou élément
  caché, purifiée par `phil/markup`, figée à la publication. Effacer un abonné laisse l'archive telle quelle.
- `ArchiveReader`, et `IssueFeed` avec `FeedItem`, les derniers numéros publiés pour un fil ; le port `IssueUrls` et
  `RouterIssueUrls`.
- `DbalArchiveRepository`, `ArchiveSchema` sur les tables `phil_newsletter_archive` et `phil_newsletter_archive_tag`,
  les instants en `datetime_utc_immutable`, et `ArchiveSchemaListener` pour l'ORM.
- Les pages : la liste, une page à la fois, filtrée par liste et par étiquette ; un numéro à son slug, avec son adresse
  canonique et ses données Open Graph ; un numéro partagé, jamais mis en cache ni indexé, sans `Referer` ; une 404 pour
  ce qui n'est pas public. Leurs gabarits Twig et leurs textes en anglais et en français.
- La commande `phil:newsletter-archive` : publier, retirer, partager, révoquer et réétiqueter.
- La recette Flex, dans `recipe/0.1`.
- La cible de fuzzing des jetons de lien.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
