<!-- phil-dev source-sha256=80cf5701694430741bafecbc287b3a09c62dd563597a6440e4c4d237dd7d7e54 -->
# Installation

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring`, `phil/url`, Symfony 8.2.2 ou plus récent, Doctrine ORM 3.7 et Twig 3.32.1.
Les intégrations sont facultatives, chacune enregistrée seulement lorsque son paquet ou son bundle est présent :

| Paquet ou bundle | Ce qu'il apporte |
|---|---|
| DoctrineBundle | Les déclarations dans la table `phil_licensing_declaration`, la garde d'exportation, la page. |
| TwigBundle | La page de licence et d'attribution, les fonctions Twig. |
| `symfony/translation` | La page et les messages en anglais et en français. |
| `phil/ujo` | La page sous forme de document UJO (Universal JSON Output). |
| `phil/structured-data` | La licence d'une œuvre en JSON-LD. |
| `phil/paged-media-bundle` | La garde d'exportation avant chaque impression qui nomme son œuvre, et l'impression stricte. |
| `symfony/form` et `symfony/validator` | Le formulaire d'attribution et l'assistant de licence par étapes. |
| SecurityBundle | Le voter `PHIL_LICENSING_EXPORT`. |

## Installer

```sh
composer require phil/licensing-bundle
```

```php
// config/bundles.php
return [
    // …
    Phil\LicensingBundle\PhilLicensingBundle::class => ['all' => true],
];
```

## La table

Avec DoctrineBundle, le bundle associe `LicenseDeclaration` à la table `phil_licensing_declaration` : les migrations de
l'application la créent.

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

| Colonne | Type | Contenu |
|---|---|---|
| `id` | `CHAR(36)` | Un UUID v7. |
| `subject_type`, `subject_id` | `VARCHAR(128)`, `VARCHAR(64)` | Le sujet ; une déclaration par sujet, avec une clé unique sur les deux. |
| `license` | `VARCHAR(64)` | Le code de la licence dans le catalogue. |
| `notice`, `reserved_material`, `product_identity`, `designated_content`, `license_text` | `TEXT`, nullable | Ce que la licence demande à l'œuvre de déclarer. |
| `attributions` | JSON | Les attributions, dans l'ordre. |
| `declared_at`, `changed_at` | `DATETIME_IMMUTABLE` | Le moment de la déclaration et celui du dernier changement. |
| `version` | `INTEGER` | Le verrou optimiste de Doctrine. |

Sans DoctrineBundle, l'application nomme son propre dépôt : voir [Configuration](configuration.md).

### Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, `subject_type` et `subject_id`
prennent `utf8mb4_bin`, que `BinaryKeysListener` pose sur le mappage : les œuvres `aB3` et `Ab3` ont chacune leur
licence. PostgreSQL et SQLite comparent déjà ces identifiants octet par octet.

### Mise à niveau depuis 0.2

Jusqu'à la 0.3, ces colonnes gardaient sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme si elle est grande. Chaque ligne est gardée. Sur PostgreSQL
et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `aB3` avait une déclaration, `Ab3` était montrée avec
sa licence et ne pouvait pas avoir la sienne : après la migration, elle n'en a aucune, et reste à déclarer. Un
changement ou un retrait voulu pour `Ab3` a touché la déclaration d'`aB3` : vérifiez-la. Des identifiants qui ne
diffèrent jamais par la casse, nombres ou UUID, n'étaient pas exposés.
