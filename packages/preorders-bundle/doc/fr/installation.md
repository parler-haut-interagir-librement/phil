<!-- phil-dev source-sha256=292a7e9517be2df3d00b054546645319f6ae792a2402a438ae6f5500fcf966b8 -->
# Installation

```sh
composer require phil/preorders-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php`, après phil/commerce-bundle, dont il emploie les ventes
différées :

```php
Phil\CommerceBundle\PhilCommerceBundle::class => ['all' => true],
Phil\PreordersBundle\PhilPreordersBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent et Symfony 8.2 ou plus récent. Son magasin Doctrine ajoute deux tables au
schéma que l'ORM génère pour sa connexion : `bin/console doctrine:migrations:diff` écrit la migration qui les crée.

| Table | Ce qu'elle garde |
|---|---|
| `phil_preorders_releases` | Les sorties : clé, date estimée, heure de verrouillage, état, heure de sortie |
| `phil_preorders_preorders` | Les précommandes : numéro de commande, sortie, lignes en JSON, heure de la commande, état, heure de clôture |
