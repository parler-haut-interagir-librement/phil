<!-- phil-dev source-sha256=cdff8128c245d363079eeee36742205e7ab4f368bb6874b01d6af94e0403acba -->
# Installation

```sh
composer require phil/membership-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\MembershipBundle\PhilMembershipBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine ORM 3.8 ou plus récent. Sans
DoctrineBundle, le bundle n'enregistre aucun service : une application qui stocke les adhésions autrement les déclare
elle-même, avec son propre `MembershipRepository`.

## Les tables

Avec DoctrineBundle, le bundle mappe ses modèles du Domain — `phil_membership`, `phil_membership_attached` et
`phil_membership_use` — et Doctrine Migrations les génère avec celles de l'application :

```sh
bin/console doctrine:migrations:diff
```

## L'adresse de la carte de membre

L'adresse qu'ouvre le code QR d'une carte de membre s'importe sous le préfixe que choisit l'application :

```yaml
# config/routes/phil_membership.yaml
phil_membership:
    resource: '@PhilMembershipBundle/config/routes.php'
    prefix: /membership
```

L'application dessine elle-même le code QR, avec phil/qr-code-bundle par exemple :

```twig
{{ qr_code(url('phil_membership_card', {code: membership.cardCode})) }}
```

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| phil/commerce-subscription-bundle | Requis : ses événements accordent et prolongent les adhésions que paient ses offres. |
| symfony/console | La commande `phil:membership:remind-renewals`. |
| phil/privacy-bundle | Les adhésions dans la demande d'accès d'un membre. |
