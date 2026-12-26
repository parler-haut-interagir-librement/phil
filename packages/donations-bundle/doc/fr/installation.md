<!-- phil-dev source-sha256=fd6eb5b60b164418c10954c764aee6b1a6df4bb7b033d4be9f745494eadf9ff3 -->
# Installation

```sh
composer require phil/donations-bundle
```

Symfony Flex inscrit le bundle et écrit `config/packages/phil_donations.yaml`. Sans Flex, inscrivez-le dans
`config/bundles.php`, après `PhilCommerceBundle` :

```php
Phil\DonationsBundle\PhilDonationsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, avec les extensions filter et mbstring, Symfony 8.2 ou plus récent,
`phil/commerce-bundle` avec ses dépôts Doctrine, le service `translator` de FrameworkBundle, et Doctrine DBAL 4.6 ou
plus récent. Les courriels demandent aussi l'extension intl.

## Les tables

Les dons et les engagements vivent dans deux tables de la connexion DBAL `phil_donations.connection`, `default` à moins
d'une autre configuration : `phil_donation` et `phil_donation_pledge`. Avec l'ORM installé, le bundle les ajoute au
schéma qu'il génère, et `doctrine:migrations:diff` écrit la migration qui les crée. Sans l'ORM, créez-les à partir de
`DonationTables::configure()`, à qui la plateforme est donnée pour que MySQL et MariaDB comparent les identifiants octet
par octet :

```php
foreach (DonationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```

## Taxes

Un don est vendu sous la catégorie de taxe `donation`, et un pourboire sous `platform_tip`, à moins d'une autre
configuration. Associez `donation` à aucune taxe dans le résolveur de taux du commerce : un don n'est pas une
fourniture. Un pourboire est la vente d'un service par la plateforme ; taxez-le comme ses propres ventes.
