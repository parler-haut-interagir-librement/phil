<!-- phil-dev source-sha256=49336e8a7fbfb2ae0afa7acc91b6eff37cb74a5305c99bc50dbc89d32d9a353a -->
# Installation

```sh
composer require phil/trade-in-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php`, après phil/commerce-bundle et phil/commerce-stored-value-bundle,
qui accorde le crédit en magasin :

```php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle::class => ['all' => true],
Phil\TradeInBundle\PhilTradeInBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-json` et `ext-mbstring`, Symfony 8.2 ou une version
plus récente, Doctrine DBAL 4.6 et ORM 3.8.

## Les tables

Avec le stockage `doctrine`, le bundle garde deux tables sur sa connexion : `phil_trade_in_trade_ins`, une ligne par
reprise, et `phil_trade_in_buylist`, une ligne par article et par état. Elles sont ajoutées au schéma que l'ORM génère
pour cette connexion ; les migrations de l'application les créent donc :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Gardez le bundle sur la connexion de phil/commerce-stored-value-bundle : le crédit d'une reprise et son paiement sont
alors validés dans une même transaction.
