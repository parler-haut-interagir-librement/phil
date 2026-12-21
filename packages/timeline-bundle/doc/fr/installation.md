<!-- phil-dev source-sha256=00fcdb60ef19c6c7e0921b90b69db8595f9fd0a12e2e93eaf6a2bb668d53716d -->
# Installation

```sh
composer require phil/timeline-bundle
```

Symfony Flex inscrit le bundle et copie `config/packages/phil_timeline.yaml`, ses options en commentaire. Sans Flex,
inscrivez-le dans `config/bundles.php` :

```php
Phil\TimelineBundle\PhilTimelineBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-intl`, `ext-mbstring` et `ext-uri`, et Symfony 8.2 ou
une version plus récente.

## Les paquets facultatifs

| Paquet | Pour |
|---|---|
| `twig/twig` 3.32.1 ou plus récent | Les fonctions `timeline()`, `timeline_view()`, `timeline_span()`, `timeline_text()`, le filtre `timeline_date`, et celles de la vue chronique |
| `symfony/translation` | Les textes et les dates des gabarits dans la langue de la requête ; sans lui, les textes anglais et français du bundle |
| `doctrine/dbal` 4 | Le magasin `doctrine` des entrées saisies à la main |
| `doctrine/orm` 3 | La table de ce magasin ajoutée au schéma que génère l'ORM, pour qu'une migration la crée |

## La table des entrées

Avec le magasin `doctrine` et Doctrine ORM, la table `phil_timeline_entry` rejoint le schéma que l'ORM compare à la
base de données : `doctrine:migrations:diff` écrit la migration qui la crée. Sans l'ORM, créez-la à partir de
`TimelineTables::configure()`, qui l'ajoute à un schéma DBAL.

## La feuille de style

Les gabarits emploient les classes de la frise du kit PHIL UX, `isTimeline`, `isTimelineItem`, `isTimelineDate` et
`isTimelineContent`, que dessine la feuille de style de `phil/ux-css`. Sans elle, une ligne du temps est une liste
ordonnée.
