<!-- phil-dev source-sha256=1d920f8bb6f27bc2c0d5806db3528a2192af469507d0a386cedbc66d78202f37 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/taxonomy-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.2.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.2.1-alpha - 2026-12-08

### Modifié

- Exige la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), et de chaque dépendance de
  développement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2, `symfony/translation-contracts` 3.8).

### Sécurité

- `DoctrineTaxonomyRepository::branchIds()` nomme le caractère d'échappement de son `LIKE`, `!`, et l'échappe avec les
  jokers : les barres obliques inverses qu'il ajoutait ne signifiaient rien pour SQLite, qui n'a pas de caractère
  d'échappement par défaut, de sorte qu'un chemin contenant `_` ou `%` n'y trouvait aucune branche. Les identifiants du
  bundle sont des UUID, qui n'en contiennent aucun ; un chemin n'en dépend plus.

## 0.2.0-alpha - 2026-11-18

Les clés des étiquettes, des catégories et des affectations se comparent octet par octet sur MySQL
et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id` et `slug` de `phil_taxonomy_tag`, `id`, `category_key`, `parent` et `path` de
  `phil_taxonomy_category`, `id`, `category` et `locale` de `phil_taxonomy_category_translation`, et `id`, `term_type`,
  `term_id`, `resource_kind` et `resource_id` de `phil_taxonomy_assignment` prennent le jeu de caractères `utf8mb4` et
  la collation `utf8mb4_bin` dans le schéma que génère l'ORM, au moyen de `Infrastructure\Doctrine\BinaryKeysListener`.
  PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.
- `doctrine/dbal` est requis, déjà requis par `doctrine/orm` : `BinaryKeysListener` lit la plateforme de la connexion.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, l'étiquette `Doc-A` était trouvée pour
  `doc-a` et le *slug* unique refusait la seconde, et les termes de la ressource `Doc-A` étaient énumérés pour `doc-a`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- Les entités `Tag`, un nom de 1 à `Tag::MAX_LENGTH` (100) caractères, `Category`, à une profondeur de 10 au plus,
  `CategoryTranslation` et `Assignment` ; les exceptions `TaxonomyException` et `InvalidTaxonomy` ; le port
  `TaxonomyRepository`, qui lit les étiquettes, les catégories et les traductions par listes en une seule requête. Les
  ressources sont des `ResourceReference` de `phil/resource`, dont une référence mal formée lance l'`InvalidResource`.
- `Taxonomy` et `CategoryNode` : les *slugs* des étiquettes et les clés des catégories sont des `Slug` de `phil/slug`,
  faits par un `Slugger` — celui qui translittère, au plus 128 caractères par défaut — ; `Taxonomy::move()` refuse une
  branche dont la catégorie la plus profonde dépasserait la profondeur 10 ; `Taxonomy::names()`, `tree()`, `tagsOf()`
  et `categoriesOf()` lisent en un nombre fixe de requêtes, `names()` seulement les traductions de la langue, de sa
  langue de base et de la langue de repli ; `Taxonomy::mergeCategories()` lit l'arbre une fois et écrit les enfants en
  un seul *flush* ; `Taxonomy::setTags()` refuse plus de `Taxonomy::MAX_TAGS` (100) noms avec `InvalidTaxonomy`, avant
  toute requête.
- `DoctrineTaxonomyRepository`, dont `translationsOf()` prend les locales à lire.
- `PhilTaxonomyBundle`, alias d'extension `phil_taxonomy`, clés `fallback_locale` et `slugger`, l'identifiant de service
  du *slugger* des noms d'étiquettes et des clés de catégories.
- `TagsType`, dont l'option `max_tags`, 20 par défaut et au plus `Taxonomy::MAX_TAGS`, plafonne les étiquettes
  distinctes, et `TagsTransformer`, qui distingue
  les étiquettes en temps linéaire et échoue avec les messages `validators` `taxonomy.tags.too_many` et
  `taxonomy.tags.too_long` au-delà de la limite ou au-delà de 100 caractères ; `CategoryType`, dont les choix sont les
  catégories, libellées à part avec les noms
  avec lesquels leur arbre a été lu, pour que deux catégories du même nom à la même profondeur soient toutes deux
  offertes ; les libellés en anglais et en français.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
