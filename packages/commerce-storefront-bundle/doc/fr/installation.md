<!-- phil-dev source-sha256=6926e1837cbb5af9b36dfb3ef4ee917b086a02ffc7d74c824df7fc8427ad02d5 -->
# Installation

```sh
composer require phil/commerce-storefront-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_commerce_storefront.yaml` et importe les routes sous
`/shop`. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle::class => ['all' => true],
```

puis importez les routes sous le préfixe de votre choix :

```yaml
# config/routes/phil_commerce_storefront.yaml
phil_commerce_storefront:
    resource: '@PhilCommerceStorefrontBundle/config/routes.php'
    prefix: /shop
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, Twig 3.32.1 ou une
version plus récente, Symfony UX LiveComponent 3.8.1 ou une version plus récente, `phil/commerce-bundle` 0.5 et
`phil/commerce-catalog-bundle` 0.1, tous deux configurés, avec au moins un canal ouvert et un `PaymentGateway`.

## Ce que fournit l'application

| Élément | Pourquoi |
|---|---|
| FrameworkBundle avec `csrf_protection: true` | Chaque formulaire est vérifié avec le jeton CSRF sans état `phil_commerce_storefront` de Symfony ; le conteneur s'arrête avec un message quand la protection est désactivée. |
| TwigBundle et `twig/extra-bundle` (ou `twig/intl-extra`) | Les gabarits emploient `format_currency` et `format_date`. |
| TwigComponentBundle et LiveComponentBundle, avec les routes des Live Components | Le composant du panier, `PhilStorefrontCart`. |
| DoctrineBundle | Les tables `phil_storefront_cart` et `phil_storefront_checkout`, mappées d'après les entités du bundle : créez-les par une migration (`doctrine:migrations:diff`). |
| SecurityBundle | Les pages du compte et la revendication de la commande d'un invité ; sans lui, elles répondent 404. |
| `phil/access-links` et Symfony Mailer | Seulement avec `claims.enabled` : les liens de revendication et leur courriel. Créez les tables de `Phil\AccessLinks\Dbal\DbalInvitationStore` avec son `configureSchema()`. |
| Symfony Messenger | Seulement avec `claims.bus` : le lien est alors envoyé par le *worker* qui traite `SendClaimLink`. |

## La feuille de style

Les gabarits emploient les classes de la feuille de style de PHIL UX (`isCard`, `isButton`, `isPrimary`, `isBadge`…),
que le kit installe avec `ux:install --kit`. Le bundle ajoute la mise en page de ses propres pages, en une colonne sur
un téléphone, servie par AssetMapper sous le nom `phil-commerce-storefront/storefront.css` :

```twig
<link rel="stylesheet" href="{{ asset('phil-commerce-storefront/storefront.css') }}">
```

La mise en page par défaut ne charge ni feuille de style ni script ; donnez à `layout` la vôtre, qui étend la page de
votre site.

## La tâche quotidienne

Lancez `phil:storefront:sweep` une fois par jour, depuis un *cron* ou une tâche du Scheduler : elle laisse partir les
paniers inactifs et oublie les renseignements donnés au passage à la caisse une fois leur conservation terminée (voir
[Vie privée](privacy.md)).
