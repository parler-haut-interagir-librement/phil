<!-- phil-dev source-sha256=ee75b6cf5337e87105dc8954fa41e3c9bd47d26990b1fd9b4f5f5ae742416eaa -->
# Installation

```sh
composer require phil/verification-marks-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_verification_marks.yaml` et
`config/routes/phil_verification_marks.yaml`. Sans Flex, inscrivez le bundle dans `config/bundles.php` :

```php
Phil\VerificationMarksBundle\PhilVerificationMarksBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Twig 3.32.1 ou plus récent et Doctrine DBAL 4.6
ou plus récent.

## L'adresse du profil

Un site est confirmé quand sa page renvoie, avec `rel="me"`, au profil du membre sur l'application. Le bundle apprend
cette adresse de la route de la page de profil, à qui il donne l'identifiant du membre, ou d'un service qui implémente
`ProfileAddressesInterface` :

```yaml
phil_verification_marks:
    profile:
        route: app_profile          # its parameter "id" takes the identifier
```

L'adresse est absolue : le routeur a besoin de l'hôte de l'application, que donne une requête, et qu'une commande ou un
worker prend dans `framework.router.default_uri`. Sans adresse de profil, les pages n'offrent aucun site à confirmer.

## Les tables

Les marques vivent dans la table `phil_verification_marks` et les défis de domaine dans `phil_verification_challenges`,
sur la connexion Doctrine configurée. Avec doctrine/orm, le bundle les ajoute au schéma que génère l'ORM, pour que la
prochaine migration les crée :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-les à partir de `VerificationMarksTables::configure()` ; [Stockage](storage.md) décrit leurs colonnes.

## Les routes

```yaml
# config/routes/phil_verification_marks.yaml
phil_verification_marks:
    resource: '@PhilVerificationMarksBundle/config/routes.php'
    prefix: /verification
```

Les pages demandent symfony/security-bundle avec un pare-feu, et `framework.csrf_protection` ; sans l'un ou l'autre, le
conteneur refuse de se construire et le dit.

## Les lectures

Les sites et les fichiers des domaines sont lus par phil/safe-http sur le `http_client` de l'application, ou un client
natif quand il n'y en a pas : les adresses privées, de bouclage et réservées sont refusées, avant la requête et à chaque
redirection. Donnez aux lectures un User-Agent qui nomme le site et un moyen de joindre qui le fait tourner, dans
`http.user_agent`.

Les enregistrements TXT sont lus par `dns_get_record()`, le résolveur du système. Une application qui les lit
autrement — DNS sur HTTPS, un résolveur à elle — donne un service qui implémente `TxtRecordsInterface` dans
`dns.resolver`.

## Les revérifications

Un lien ou un domaine est vérifié de nouveau une période après sa dernière vérification. Activez l'horaire et
consommez-le :

```sh
bin/console messenger:consume scheduler_phil_verification_marks
```

Ou lancez `bin/console phil:verification-marks:recheck` depuis une tâche cron. [Preuves](proofs.md) explique un tour.
