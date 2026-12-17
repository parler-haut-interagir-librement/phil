<!-- phil-dev source-sha256=72494697b2601c317bd638739b0ab390c152388f718e4fd5cabde868ea0a6b14 -->
# Installation

```sh
composer require phil/guardian-consent-bundle
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente, avec Doctrine ORM
3.8 et DoctrineBundle, Mailer, Twig et la protection CSRF de Symfony Security (`framework.csrf_protection`), que toute
application web Symfony a.

## Le bundle

Enregistrez le bundle dans `config/bundles.php`, après DoctrineBundle :

```php
Phil\GuardianConsentBundle\PhilGuardianConsentBundle::class => ['all' => true],
```

Le bundle mappe lui-même ses trois modèles sur le gestionnaire d'entités par défaut : rien à ajouter sous
`doctrine.orm`.

## Les clés

Deux secrets d'au moins 32 octets chacun, lus de l'environnement ou du coffre des secrets, jamais d'un fichier
versionné :

```sh
php bin/console secrets:set GUARDIAN_CONSENT_TOKEN_KEY --random=48
php bin/console secrets:set GUARDIAN_CONSENT_GUARDIAN_KEY --random=48
```

- `token_keys` hachent les jetons des liens de confirmation. Une nouvelle clé vient en tête ; les anciennes suivent,
  jusqu'à sept, pour que les liens déjà envoyés s'ouvrent encore jusqu'à leur expiration.
- `guardian_key` nomme un parent à partir de son adresse. Elle ne change jamais : une nouvelle clé fait de chaque
  parent un nouveau parent, qui ne peut plus retirer ce qu'il a accordé avant.

## Les routes

```yaml
# config/routes/phil_guardian_consent.yaml
phil_guardian_consent:
    resource: '@PhilGuardianConsentBundle/config/routes.php'
    prefix: /guardian-consent
```

## Le pare-feu

Les pages du membre, `/request` et `/handover`, exigent un membre connecté ; la page du parent, `/confirm/{token}`,
s'atteint sans compte :

```yaml
# config/packages/security.yaml
security:
    access_control:
        - { path: ^/guardian-consent/(request|handover), roles: ROLE_USER }
```

## Les tables

Les trois tables, `phil_guardian_consent_minor`, `phil_guardian_consent_request` et `phil_guardian_consent_proof`,
viennent du schéma de l'ORM : une migration les crée.

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## Le balayage

Lancez le balayage une fois par jour, par cron ou Symfony Scheduler : il efface les demandes restées sans réponse au-delà
de leur conservation et avise les membres qui ont atteint l'âge du consentement.

```sh
php bin/console phil:guardian-consent:sweep
```
