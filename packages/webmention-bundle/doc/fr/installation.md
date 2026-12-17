<!-- phil-dev source-sha256=75c3753b76aa25a09d47ba042733e6e3050152bfec6910641ee3e33a3b28c462 -->
# Installation

```sh
composer require phil/webmention-bundle
```

Symfony Flex inscrit le bundle et copie `config/packages/phil_webmention.yaml`, ses options en commentaire, et
`config/routes/phil_webmention.yaml`, la route ci-dessous. Sans Flex, inscrivez-le dans `config/bundles.php` :

```php
Phil\WebmentionBundle\PhilWebmentionBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec les extensions DOM, libxml, mbstring, sodium et URI,
Symfony 8.2.2 ou une version plus récente avec Doctrine DBAL 4, et un service d'horloge PSR-20 : FrameworkBundle en
inscrit un quand `symfony/clock` est installé.

## La route

Le point de réception est une route du bundle, à l'adresse que l'application lui donne :

```yaml
# config/routes/phil_webmention.yaml
phil_webmention:
    resource: '@PhilWebmentionBundle/config/routes.php'
    prefix: /webmention
```

Il ne prend qu'un `POST`. Le bundle le nomme sur les pages HTML de ses hôtes par un en-tête `Link` ; une page qui le
nomme aussi dans son `head` peut écrire `<link rel="webmention" href="{{ url('phil_webmention_receive') }}">`.

## La table

Avec `store: doctrine`, le défaut, les mentions vivent dans la table `phil_webmention_mentions` de la connexion que
nomme `connection`. Le bundle l'ajoute au schéma que génère l'ORM : `doctrine:migrations:diff` écrit la migration qui
la crée.

## La vérification

Le point de réception garde les mentions ; `phil:webmention:verify` lit leurs sources. Lancez-la souvent, chaque minute
par exemple, depuis cron ou Symfony Scheduler :

```sh
bin/console phil:webmention:verify --limit=50
```

Une mention attend cette commande avant de pouvoir être montrée. Le processus qui la lance devrait être celui qui peut
joindre les autres sites : le point de réception, lui, ne le fait jamais.

## La purge

`phil:webmention:purge` efface les mentions rejetées et disparues plus vieilles que `retention_days`. Lancez-la une fois
par jour :

```sh
bin/console phil:webmention:purge
```
