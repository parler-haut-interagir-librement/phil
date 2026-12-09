<!-- phil-dev source-sha256=2e855c46a46b52778fa8466b41d33a41fb90febcf5d07f299ed571fce1b77824 -->
# Installation

```sh
composer require phil/coupons-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` :

```php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec mbstring, Symfony 8.2 ou plus récent avec Doctrine DBAL 4, un service
d'horloge PSR-20 — FrameworkBundle en inscrit un quand `symfony/clock` est installé — et `phil/money`.

## Les tables

Avec le magasin par défaut, `doctrine`, le bundle garde ses offres, ses codes et leurs usages dans trois tables de la
connexion que nomme `connection` : `phil_coupons_offers`, `phil_coupons_codes` et `phil_coupons_redemptions`. Il les
ajoute au schéma que l'ORM génère pour cette connexion, pour que les migrations les créent :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## Le lien

Un lien qui ouvre la boutique avec un code appliqué demande une session : l'écouteur du bundle y garde le code, et
laisse tranquille une requête sans session. Réglez `framework.session` dans l'application.
