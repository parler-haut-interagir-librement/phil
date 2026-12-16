<!-- phil-dev source-sha256=31e5b5c26fd66f5ad1949ee64a3acfe403f131a1dab67d8ff3b54acbcbb5e754 -->
# Installation

```sh
composer require phil/age-gate-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_age_gate.yaml` et
`config/routes/phil_age_gate.yaml`. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\AgeGateBundle\PhilAgeGateBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Twig 3.31 ou plus récent. La réponse vit dans
la session : activez `framework.session`. Le formulaire est traduit : activez `framework.translator`.

## La route

```yaml
# config/routes/phil_age_gate.yaml
phil_age_gate:
    resource: '@PhilAgeGateBundle/config/routes.php'
    prefix: /age
```

Le formulaire y est envoyé, et demande `framework.csrf_protection` ; sans elle, le conteneur refuse de se construire,
à moins que `phil_age_gate.form` vaille `false`.

## Le voteur

Avec symfony/security-bundle, `is_granted('PHIL_AGE_GATE', …)` interroge le voteur du bundle, sur toute page que couvre
un pare-feu ; le visiteur n'a pas à se connecter. Sans Security, la fonction Twig `phil_age_gate()` décide seule.

## La session

Le bundle ne lit la session que si le visiteur en a déjà une : une page pour tous n'en ouvre aucune, et peut rester en
cache. Le formulaire l'ouvre, pour son jeton CSRF. La réponse dure alors autant que la session, et finit avec elle,
déconnexion comprise.
