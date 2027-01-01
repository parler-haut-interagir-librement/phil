<!-- phil-dev source-sha256=c741e1ec6c715b48fef84d14f09ca044cb5284b6d29c30e36a77cf59d570b096 -->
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

### Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, `member_id` et `guardian_id`
prennent `utf8mb4_bin`, que `BinaryKeysListener` pose sur le mappage : l'âge et les consentements d'`Ann` ne sont jamais
ceux d'`ann`. PostgreSQL et SQLite comparent déjà ces identifiants octet par octet.

### Mise à niveau depuis 0.2

La table `phil_guardian_consent_minor` gagne `handover_tried_at`, vide : `doctrine:migrations:diff` écrit la migration,
à exécuter avant le nouveau code. Un `Notifier` ou un `MinorStore` propre à l'application suit les contrats de
`phil/guardian-consent` 0.2.

Si une date de naissance a été corrigée après qu'un membre a confirmé ses choix, l'inscrire de nouveau oublie la
passation faite trop jeune. Pour réparer plutôt toutes les fiches d'un coup, exécutez ceci une fois :

```sql
-- MySQL and MariaDB
UPDATE phil_guardian_consent_minor SET handover_noticed_at = NULL, handed_over_at = NULL
WHERE DATE_FORMAT(handed_over_at, '%Y-%m-%d') < consent_age_on;
-- PostgreSQL
UPDATE phil_guardian_consent_minor SET handover_noticed_at = NULL, handed_over_at = NULL
WHERE TO_CHAR(handed_over_at, 'YYYY-MM-DD') < consent_age_on;
```

La base compare en UTC. À l'est de Greenwich, un choix fait dans les premières heures du bon jour peut être redemandé,
sans danger ; à l'ouest, un choix fait la veille au soir peut échapper à la requête.

Un gabarit de courriel qui vous est propre demande les changements de [Pages et messages](pages.md#les-courriels).

### Mise à niveau depuis 0.1

Jusqu'à la 0.2, ces colonnes gardaient sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme si l'une est grande. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Inscrire `ann` quand `Ann` l'était déjà remplaçait la date
où `Ann` atteint l'âge du consentement par celle d'`ann`, sans ajouter de ligne : `ann` n'en a pas, et reste à inscrire
de nouveau, après avoir vérifié la date d'`Ann`. Les consentements de l'une étaient ceux de l'autre. Un effacement fait
pour l'une des deux a aussi enlevé l'âge et les preuves de l'autre, ce que les tables ne permettent pas de défaire.

## Le balayage

Lancez le balayage une fois par jour, par cron ou Symfony Scheduler : il efface les demandes restées sans réponse au-delà
de leur conservation et avise les membres qui ont atteint l'âge du consentement. Un avis en échec est réessayé à
l'exécution suivante, de même que l'avis d'un membre sans adresse ; quand un avis a échoué, la commande nomme le membre
et la classe de l'erreur, et finit en échec, pour que le planificateur le montre.

```sh
php bin/console phil:guardian-consent:sweep
```
