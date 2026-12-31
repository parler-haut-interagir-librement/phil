<!-- phil-dev source-sha256=7341f02dbc2e6172318c328f92c5084445c88da08b5b26e6333fb8d6c8ae3b98 -->
# phil/availability-bundle

[English](README.md)

**Absences, heures spéciales et jours fériés de ce qui se réserve dans Symfony : les nouvelles réservations refusées avec un
message public, celles déjà faites listées.**

phil/availability-bundle met [phil/availability](https://github.com/parler-haut-interagir-librement/availability) dans une application qui a déjà
phil/reservation-bundle. Une personne, une salle ou un équipement est en absence d'un jour à un autre. Toute nouvelle
réservation entre les deux est refusée, d'où qu'elle vienne. Le visiteur lit une note publique et le nom d'un remplaçant
libre. Les réservations déjà faites restent, et une page liste celles à déplacer.

Ses services sont essayés sur SQLite, MySQL, MariaDB et PostgreSQL, et ses pages au travers d'un noyau. Aucune page n'a
encore été ouverte dans un navigateur, au clavier ou avec un lecteur d'écran.

## État

| Partie | État |
|---|---|
| Les absences respectées par toute nouvelle réservation, et celles déjà faites listées | Implémenté et testé |
| Les dates à part : des heures à elles, ou fermées | Implémenté et testé |
| Les jours fériés, d'un flux iCalendar ou de `phil/almanac-bundle` | Implémenté et testé |
| Les pages d'une personne et d'un responsable | Implémenté et testé |
| Le message public sur les pages de `phil/booking-bundle` | Implémenté et testé |
| Les absences dans les vues de `phil/calendar-bundle` | Implémenté et testé |
| L'export et l'effacement, avec `phil/privacy-bundle` | Implémenté et testé |
| Une absence d'une partie de la capacité seulement | Pas dans cette version |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, tables, pages, tâches planifiées. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utilisation](doc/fr/usage.md) | Absences, remplaçants, dates à part, jours fériés, et les limites de chacun. |
| [Vie privée](doc/fr/privacy.md) | Qui lit quoi, combien de temps c'est gardé, l'export et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements et les gabarits. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les vôtres. |
| [Référence](doc/fr/reference.md) | Les services, les routes, les commandes et les tables. |

## Démarrage rapide

```yaml
# config/packages/phil_availability.yaml
phil_availability:
    manager_role: ROLE_AVAILABILITY_MANAGER
    retention_days: 90
    holidays:
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
```

```yaml
# config/routes/phil_availability.yaml
phil_availability:
    resource: '@PhilAvailabilityBundle/config/routes.php'
    prefix: /absences
```

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou plus, l'ORM de Doctrine, et
`phil/reservation-bundle` 0.3 ou plus. [Installation](doc/fr/installation.md) nomme ce que demandent aussi les pages et les
jours fériés.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
