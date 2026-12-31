<!-- phil-dev source-sha256=8ad6e9ede8848619cd86981dffc4c724db43d875d5a5e1fab0617e1dd1ca5a4c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/almanac-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `eclipses.visible_from`, la région du site, des noms de `places` ; `eclipses.only_visible`, qui laisse de côté les
  éclipses que la région ne voit pas ; `eclipses.region`, son nom. Par défaut, toutes les éclipses sont montrées, comme
  avant.
- `almanac_eclipse_view()` et `almanac_eclipse_mention()` dans Twig, pour une éclipse ou une date de l'almanach : ce que
  la région voit et quand, et la phrase qui le dit, en français et en anglais. `Application\LocalEclipses`, leur service.

### Modifié

- Exige `phil/almanac` 0.3, la version mineure qu'ouvre sa branche principale, qui calcule d'où une éclipse se voit, et
  `symfony/translation-contracts`.

## 0.2.2-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.
- Exige `phil/almanac` 0.2, la version mineure publiée le 2026-12-08, et aucune plus ancienne.

### Sécurité

- Exige `symfony/form`, `symfony/http-kernel` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du
  2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.0-alpha - 2026-11-20

La clé d'une date stockée se compare octet par octet sur MySQL et MariaDB. Voir
[Mise à niveau depuis 0.1](doc/fr/stored-dates.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM et enregistré avec
  `database: true`, et ses `FIELDS` : les champs qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `date_key` de `phil_almanac_date` prend le jeu de caractères `utf8mb4` et la collation
  `utf8mb4_bin` dans le schéma que génère l'ORM, au moyen de `Infrastructure\Doctrine\BinaryKeysListener`. PostgreSQL
  et SQLite gardent leur valeur par défaut, qui compare déjà les octets. La migration, qu'écrit
  `doctrine:migrations:diff` :

  ```sql
  -- MySQL and MariaDB
  ALTER TABLE phil_almanac_date MODIFY date_key VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
  -- PostgreSQL and SQLite: nothing to run.
  ```

  Appliquez-la avec `doctrine:migrations:migrate`, ou lancez l'instruction à la main sur MySQL et MariaDB ; voir le
  [guide de mise à niveau](doc/fr/stored-dates.md#mise-à-niveau-depuis-01).

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, une ligne écrite `Harvest` ou `harvést` hors
  du bundle était trouvée pour la date `harvest`, qui prenait alors ses règles, et empêchait d'enregistrer `harvest`.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Domain\Model\StoredDate` sur `phil_almanac_date`, le port `StoredDateRepository` et `DoctrineStoredDateRepository`,
  qui lit la table une fois jusqu'à ce qu'une date soit enregistrée ou retirée par lui, ou que `reset()` — étiqueté
  `kernel.reset` — soit appelé.
- `Application\ConfiguredDates`, `Definitions`, `AlmanacFactory` et le service `Phil\Almanac\Almanac`, construit à la
  demande ; `DateDraft`.
- `PhilAlmanacBundle`, alias d'extension `phil_almanac` : `timezone`, `database` et `dates` — titre, règle, fin, jours,
  toute la journée, étiquettes —, chaque date lue à la construction du conteneur, sa clé gardée telle qu'écrite ;
  `eclipses`, qui déclare `solar-eclipse` et `lunar-eclipse` à leur instant ; `places`, par latitude, longitude et
  fuseau horaire, et le service `Application\Places`.
- La fonction Twig `almanac_dates`, qui prend tout `DateTimeInterface` pour ses bornes ; `sun_times` et
  `almanac_eclipses`, de `Infrastructure\Twig\SkyExtension`.
- `StoredDateType` et le transformateur de ses étiquettes, qui garde chaque étiquette une seule fois ; les messages de
  validation en anglais et en français.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
