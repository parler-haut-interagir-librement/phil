<!-- phil-dev source-sha256=21f36fc09a48c5b68670022d5cabc6bfd12471de98ae06b4889cef1abc18cb04 -->
# Installation

```sh
composer require phil/commerce-payment-plans-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_commerce_payment_plans.yaml` ;
aucun plan offert tant que ses conditions n'y sont pas écrites. Sans Flex, enregistrez le bundle dans `config/bundles.php`, après `PhilCommerceBundle` :

```php
Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension mbstring, Symfony 8.2 ou une version plus
récente, `phil/commerce-bundle` et Doctrine DBAL 4.6 ou une version plus récente.

## Les tables

Les plans vivent dans deux tables de la connexion DBAL `phil_commerce_payment_plans.connection`, `default` sauf
configuration contraire : `phil_commerce_payment_plan` et `phil_commerce_payment_plan_instalment`. Avec l'ORM installé,
le bundle les ajoute au schéma qu'il génère, si bien que `doctrine:migrations:diff` écrit la migration qui les crée.
Sans l'ORM, créez-les à partir de `PaymentPlanTables::configure()` :

```php
foreach (PaymentPlanTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
    $connection->executeStatement($sql);
}
```

Les ventes différées qu'ouvrent les plans vivent dans la table de `phil/commerce-bundle`, `phil_commerce_deferred_sale`.
