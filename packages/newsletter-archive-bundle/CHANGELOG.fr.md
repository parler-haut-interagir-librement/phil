<!-- phil-dev source-sha256=d6ce5216c4aebccb69341f9727a596e794466491968c7385964ed734dfa71c6d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/newsletter-archive-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.7-alpha.

### Sécurité

- Exige `phil/newsletter-bundle` 0.11.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. Exécutez sa migration, qui ajoute des colonnes et des index.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.1.6-alpha - 2026-12-29

**À la mise à niveau** : rien à exécuter sur MySQL ou PostgreSQL, où les index sont déjà là sous les mêmes noms. Si une
migration qui les retirait a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit la table avec ses lignes ; d'ici là, les
anciennes contraintes refusent toujours les doublons.

### Sécurité

- Demande `phil/newsletter-bundle` 0.10, et n'accepte plus les versions antérieures, où MySQL prenait pour une seule
  deux adresses qui diffèrent par un accent. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/slug-bundle` avant la 0.3.0-alpha quand il est installé, où MySQL mêlait les historiques de deux sujets ;
  les versions antérieures ne sont plus acceptées.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui gardent un slug et un lien pour
  un seul numéro, `phil_newsletter_archive_slug` et `phil_newsletter_archive_link` : chaque diff après le premier le
  faisait, et cette migration les enlevait sur MySQL et échouait sur PostgreSQL. Les tables les déclarent maintenant
  comme des index uniques, ce que Doctrine relit.

## 0.1.5-alpha - 2026-12-26

### Sécurité

- Refuse `phil/social-cards` avant la 0.1.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/newsletter-bundle` 0.9, qui refuse les listes d'un site sans `base_url` au lieu de faire mener leurs
  messages à l'hôte du routeur ; les versions antérieures ne sont plus acceptées.
- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-22

### Modifié

- Un test tient la page de l'archive à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/newsletter-bundle` 0.8.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-18

### Modifié

- Le paquet s'appelle désormais `phil/newsletter-archive-bundle`, comme le disent sa classe
  `PhilNewsletterArchiveBundle` et son type `symfony-bundle` : son espace de noms est `Phil\NewsletterArchiveBundle\`.
  `phil/newsletter-archive` ne sort plus ; il n'y a pas d'alias.
- Exige `phil/markup` 0.4, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Exige `phil/newsletter-bundle` 0.6, la version mineure publiée le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/serializer` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/newsletter-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/newsletter-bundle` 0.5.2-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son
  correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]` et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.
- L'archive lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une valeur qui n'est
  pas un nombre entier (`?page=abc`, `?page=0`, `?page=-3`) montre la première page, dont l'adresse canonique est celle
  de l'archive, au lieu de répondre 404 ; une page au-dessus de 1 000 se lit comme la 1 000e, et une page après la
  dernière répond toujours 404.

### Sécurité

- Exige `phil/newsletter-bundle` 0.5, la mineure publiée le 2026-12-01 : la 0.4.0-alpha et les précédentes, dont le bac
  à sable laissait un gabarit lire les propriétés publiques d'un objet du contexte jusqu'à la 0.4.1-alpha, ne sont plus
  acceptées.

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
