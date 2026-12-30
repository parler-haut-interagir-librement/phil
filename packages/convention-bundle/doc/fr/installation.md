<!-- phil-dev source-sha256=222855099010d908c7940498e3c9f8c84c0a115efe7e431d0eca0df900226df9 -->
# Installation

```sh
composer require phil/convention-bundle
```

Puis enregistrez le bundle dans `config/bundles.php`, après `phil/calendar-bundle` :

```php
Phil\CalendarBundle\PhilCalendarBundle::class => ['all' => true],
Phil\ConventionBundle\PhilConventionBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4. Sans `phil/calendar-bundle`
enregistré, coupez la publication : `phil_convention.calendar: false`. Les inscriptions se font sous des
verrous : configurez `framework.lock` avec un magasin que tous les serveurs partagent (`symfony/lock` vient avec le
bundle), sans quoi le conteneur ne se construit pas ; voir
[Plusieurs personnes à la fois](programme.md#plusieurs-personnes-à-la-fois). Pour vendre les places des séances
payantes, enregistrez `phil/commerce-bundle` ; voir [Séances payantes](programme.md#séances-payantes).

## Les tables

Le magasin par défaut garde la programmation dans cinq tables de la connexion DBAL `default` :
`phil_convention_rooms`, `phil_convention_slots`, `phil_convention_sessions`, `phil_convention_sign_ups` et
`phil_convention_refunds`. Quand l'ORM est installé, le bundle les ajoute au schéma qu'il génère pour cette connexion ;
la migration vient donc de la commande habituelle :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-les depuis `ProgrammeTables::configure()`, qui les ajoute à un `Schema` de DBAL. Sur MySQL et
MariaDB, les identifiants et les références des personnes prennent la collation `utf8mb4_bin`, pour se comparer octet
par octet.
