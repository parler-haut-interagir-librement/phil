<!-- phil-dev source-sha256=08c61ca99e9a6f5daee016f79938c5dfb4e82384aef1e6c9c4ebc773456e55d7 -->
# Installation

```sh
composer require phil/invoicing-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php`, après phil/commerce-bundle, dont le registre des documents
numérote les factures :

```php
Phil\InvoicingBundle\PhilInvoicingBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-filter`, `ext-json` et `ext-mbstring`, Symfony 8.2 ou
plus récent, Doctrine DBAL 4.6 et phil/commerce-bundle, en 0.7.1-alpha ou plus récent avec le magasin `doctrine` :
avant, seule la première facture peut être émise.

## La table

Les factures sont gardées dans une table, `phil_invoicing_invoices`, sur la connexion du gestionnaire d'entités de
phil/commerce-bundle. Le bundle l'ajoute au schéma que l'ORM génère pour cette connexion, pour que Doctrine Migrations
en écrive la migration :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, `InvoicingTables::configure()` l'ajoute à un schéma à vous.

## Les relances

Lancez les relances une fois par jour, par le planificateur ou par cron :

```sh
bin/console phil:invoicing:remind
```
