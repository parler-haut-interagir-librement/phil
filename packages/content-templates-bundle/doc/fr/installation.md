<!-- phil-dev source-sha256=9d0d8e65c19552fd0d5b12ccfd4485eaab1cc1d389de61ab12acd7fe3c8e7e6e -->
# Installation

```sh
composer require phil/content-templates-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\ContentTemplatesBundle\PhilContentTemplatesBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6.

## Les tables

Avec le magasin `doctrine`, le bundle ajoute ses deux tables au schéma que l'ORM génère pour sa connexion :
`doctrine:migrations:diff` écrit la migration qui les crée.

| Table | Contient |
|---|---|
| `phil_content_templates` | Une ligne par gabarit : son identifiant, son usage, sa portée, son libellé, son format et sa description, et ses corps, champs, questions guides et variables en JSON. |
| `phil_content_template_defaults` | Le gabarit par défaut de chaque usage et de chaque portée. |

Un gabarit lu de sa ligne est vérifié en entier de nouveau par `Template::of()` : une règle resserrée depuis son
enregistrement l'atteint, et une `InvalidSyntax` ou une `InvalidTemplate` dit laquelle. Sur MySQL et MariaDB, les
identifiants et les clés sont gardés avec la collation `utf8mb4_bin`, pour se comparer octet par octet, comme sur
PostgreSQL et SQLite.

## Les routes

La page qui choisit un gabarit s'active par `chooser`, et ses routes s'importent sous un préfixe, derrière le pare-feu
de l'application :

```yaml
# config/routes/phil_content_templates.yaml
phil_content_templates:
    resource: '@PhilContentTemplatesBundle/config/routes.php'
    prefix: /templates
```
