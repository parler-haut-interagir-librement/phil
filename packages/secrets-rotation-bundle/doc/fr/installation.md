<!-- phil-dev source-sha256=92e5311ec295bb52924191d8f092e977d5dc1394bd3d40b1a6cec3de128abd0d -->
# Installation

```sh
composer require phil/secrets-rotation-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, si Symfony Flex ne l'a pas fait :

```php
Phil\SecretsRotationBundle\PhilSecretsRotationBundle::class => ['all' => true],
```

Le bundle exige PHP 8.5 ou une version plus récente avec `ext-sodium`, Symfony 8.2 et le service `clock` de
FrameworkBundle. `symfony/console` apporte les commandes, `symfony/scheduler` l'avance quotidienne.

## Le premier secret

Déclarez chaque secret une fois, avec sa politique de retrait : la vie du plus long jeton que sa clé précédente a
signé, pour une clé de signature ; `after_rewrap` pour une clé qui chiffre ; `forever` pour une liste de recherche par
empreinte.

```yaml
# config/packages/phil_secrets_rotation.yaml
phil_secrets_rotation:
    secrets:
        remember-me:
            retirement: after
            retirement_window: P90D
            max_age: P30D
            propagation: PT10M
            impact: 'Members signed in by a cookie older than 90 days sign in again.'
```

Initialisez ensuite les anneaux, à chaque déploiement, avant que l'application ne les lise :

```sh
bin/console phil:secrets-rotation:advance
```

Les anneaux sont gardés dans `var/secrets-rotation/`, un fichier par secret lisible par son seul propriétaire, dans un
dossier que le bundle crée pour son seul propriétaire. Chaque instance doit lire les mêmes anneaux : sur plusieurs
serveurs, mettez le dossier sur un volume partagé, ou donnez au bundle un magasin propre à l'application
([points d'extension](extension-points.md)). Gardez-le hors de la racine web, et hors des sauvegardes que d'autres
lisent.

## L'avance quotidienne

Avec `symfony/scheduler`, le calendrier `phil_secrets_rotation` envoie `AdvanceSecrets` une fois par jour ; faites
tourner son transport avec les autres :

```sh
bin/console messenger:consume scheduler_phil_secrets_rotation
```

Le calendrier a un état et ne lance que la dernière exécution manquée après un arrêt. Sans le Scheduler, lancez
plutôt `phil:secrets-rotation:advance` une fois par jour depuis un cron. `schedule: false` écarte le calendrier.
