<!-- phil-dev source-sha256=ae1768cace2c2fb5630135c52963c28598a468ec769b914d52b4714f9aa997f4 -->
# Installation

```sh
composer require phil/reviews-bundle
```

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_reviews.yaml` avec un type de sujet et
importe les pages sous `/reviews`. Sans elle, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\ReviewsBundle\PhilReviewsBundle::class => ['all' => true],
```

déclarez au moins un type de sujet ([Configuration](configuration.md)), et importez les pages :

```yaml
# config/routes/phil_reviews.yaml
phil_reviews:
    resource: '@PhilReviewsBundle/config/routes.php'
    prefix: /reviews
```

## Les tables

Le bundle conserve ses avis par Doctrine DBAL, sur la connexion que nomme `connection`. Avec l'ORM installé, ses tables
sont ajoutées au schéma que l'ORM génère pour cette connexion, de sorte que les migrations les écrivent :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

| Table | Ce qu'elle contient |
|---|---|
| `phil_review` | Une ligne par avis, unique par sujet et par auteur. |
| `phil_review_score` | La note de chaque critère qu'un avis a noté. |
| `phil_review_superlative` | Les superlatifs qu'un avis a donnés. |
| `phil_review_vote` | Les votes d'utilité, uniques par avis et par votant. |
| `phil_review_subject` | Les notes de chaque sujet, et si ses avis sont suspendus. |

La version 0.2 ajoute à `phil_review` la colonne `version`, un entier qui vaut 0 pour les avis déjà là : écrivez et
lancez la migration comme ci-dessus avant que le nouveau code serve des requêtes.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : l'avis d'`ada` n'empêche jamais celui d'`Ada`, et le
sujet `game:Catan` n'est pas `game:catan`.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_review` | `id`, `subject_type`, `subject_id`, `author`, `response_by` |
| `phil_review_score` | `review_id`, `criterion` |
| `phil_review_superlative` | `review_id`, `label` |
| `phil_review_vote` | `review_id`, `voter` |
| `phil_review_subject` | `subject_type`, `subject_id` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

`utf8mb4_bin` ignore les espaces à la fin d'un texte ; le bundle refuse les identifiants de membres et de sujets qui en
contiennent une, si bien qu'une espace finale n'en distingue jamais deux.

### Mise à niveau depuis 0.2

Avant la 0.3, les tables que `doctrine:migrations:diff` créait sur MySQL et MariaDB gardaient la collation par défaut de
la connexion, car l'écouteur de schéma ne donnait pas la plateforme : les clés ignoraient la casse et les accents.
`doctrine:migrations:diff` écrit maintenant la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la
avec `doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. MySQL réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Les valeurs ne font que se
distinguer davantage : chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire pour la collation.

Sans l'ORM, amenez chaque table à ses nouvelles colonnes dans une migration de l'application :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ReviewsBundle\Infrastructure\Doctrine\ReviewTables;

$manager = $connection->createSchemaManager();
$tables = ReviewTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**Ce que la collation avait déjà confondu reste à réparer.** Après l'avis d'`ada`, celui d'`Ada` ou d'`adà` sur le même
sujet était refusé comme un doublon : rien n'en a été gardé, et il peut être écrit à partir de la migration. Le vote de
la deuxième personne remplaçait celui de la première. Deux sujets dont les identifiants ne diffèrent que par la casse ou
les accents partageaient une seule note : lancez `phil:reviews:recompute` après la migration.

## Les pages

Les pages ont besoin de Twig, du composant Routing de Symfony et de la protection CSRF de Symfony, et dessinent les
recettes `Rating`, `Button`, `Badge`, `Input`, `Checkbox` et `Textarea` du kit PHIL UX, installées avec le Toolkit de
Symfony UX :

```sh
composer require symfony/twig-bundle symfony/ux-twig-component phil/ux-kit-bundle
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in rating button badge input checkbox textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

Avec AssetMapper, le contrôleur Stimulus des votes est servi sans étape de construction.

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| `phil/moderation-bundle` | Les signalements dans la file unique de la modération, et les retraits sous les critères publiés. |
| `phil/privacy-bundle` | Les avis, les votes et les réponses dans l'export et l'effacement des données d'un membre. |
| `phil/structured-data` | Le `AggregateRating` de schema.org d'un sujet. |
| `phil/spam-protection-bundle` | Le pot de miel, le jeton à usage unique, la preuve de travail et les règles de contenu du formulaire d'avis. |
| `phil/rate-limit-bundle` | Les limites des formulaires, par les règles que nomme `rate_limit`. |
| `symfony/security-bundle` | Le membre courant et ceux qui répondent, à partir de l'utilisateur connecté. |
| `symfony/console` | `phil:reviews:recompute`. |

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine DBAL 4.5 ou
une version plus récente.
