<!-- phil-dev source-sha256=5dd62984fd1c7db50ae6568de81f5428ffb5a8a5b13781e4454506cd66d9ce71 -->
# Installation

```sh
composer require phil/digital-downloads-bundle
```

La recette Flex enregistre le bundle et écrit `config/packages/phil_digital_downloads.yaml`, avec le catalogue à
écrire et les pages en commentaire. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente et Symfony 8.2.2 ou une version plus récente, avec FrameworkBundle
pour ses services `uri_signer` et `clock`, et DoctrineBundle pour le magasin `doctrine`. Les pages demandent
TwigBundle, Symfony Mailer, le routeur, le traducteur et la protection CSRF de FrameworkBundle
(`framework.csrf_protection: true` ; le jeton du bundle est sans état et n'ouvre aucune session). Le pont avec le
commerce demande `phil/commerce-bundle` :

```sh
composer require phil/commerce-bundle
```

En production, les pages demandent aussi l'adresse canonique du site dans `pages.public_origin`, ou
`framework.trusted_hosts` : voir [Configuration](configuration.md).

Avec le magasin `doctrine`, `doctrine:migrations:diff` écrit la migration des trois tables. Purgez les demandes de
produits gratuits jamais confirmées une fois par jour, par une tâche cron ou Symfony Scheduler :

```sh
bin/console phil:digital-downloads:purge
```

Une application qui a vendu avec `phil/digital-downloads` 0.1 déplace ses droits, une fois, vers l'adresse de leur
commande : jusqu'à la 0.1.1, ils étaient gardés sous l'adresse entièrement en minuscules. Avec `commerce`, la commande
demande à `Recipients` l'adresse de chaque commande, dit ce qu'elle déplacerait, et le déplace avec `--force` :

```sh
bin/console phil:digital-downloads:migrate-keys
bin/console phil:digital-downloads:migrate-keys --force
```

Une clé dont les commandes donnent deux adresses, comme `Zoe@example.org` et `zoe@example.org`, est partagée par deux
boîtes : la commande ne déplace aucun de ses droits, la liste et se termine en échec, pour qu'une personne décide à qui
revient chacun. Les droits des produits gratuits, et des commandes dont `Recipients` ne donne pas l'adresse, restent où
ils sont. Un acheteur dont les droits ont été déplacés redemande sa page de téléchargement.
