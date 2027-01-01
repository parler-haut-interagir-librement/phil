<!-- phil-dev source-sha256=dc04e62ab62aa9b46bae6a1a45508edae636b74d60c703312136cc7979b574b8 -->
# Installation

```sh
composer require phil/coupons-bundle
```

Inscrivez ensuite le bundle dans `config/bundles.php` :

```php
Phil\CouponsBundle\PhilCouponsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec mbstring, Symfony 8.2.2 ou plus récent avec Doctrine DBAL 4, un service
d'horloge PSR-20 — FrameworkBundle en inscrit un quand `symfony/clock` est installé — et `phil/money`.

## Les tables

Avec le magasin par défaut, `doctrine`, le bundle garde ses offres, ses codes et leurs usages dans cinq tables de la
connexion que nomme `connection` : `phil_coupons_offers`, `phil_coupons_codes`, `phil_coupons_redemptions`,
`phil_coupons_customer_uses`, qui garde le client de chaque usage d'un code une fois par client, et
`phil_coupons_deliveries`, qui garde les codes envoyés à la personne pour qui ils ont été tirés. Il les ajoute au schéma
que l'ORM génère pour cette connexion, pour que les migrations les créent — les deux dernières aussi, après une mise à
jour depuis la 0.1 :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Les codes envoyés avant la mise à jour vers la 0.2 n'ont laissé aucune trace : une campagne commencée avant elle, envoyée
de nouveau, envoie chacun de ses codes une fois de plus.

## Les intégrations

Avec `phil/commerce-bundle` installé et `next_order.offer` réglé, le bundle écoute son événement `OrderPurchased`.
Avec `phil/notifications-bundle` inscrit, il envoie les codes comme notifications et déclare leur type. Les deux sont
suggérés, jamais exigés.

## Le lien

Un lien qui ouvre la boutique avec un code appliqué demande une session : l'écouteur du bundle y garde le code, et
laisse tranquille une requête sans session. Réglez `framework.session` dans l'application.
