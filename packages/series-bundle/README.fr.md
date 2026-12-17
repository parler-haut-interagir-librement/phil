<!-- phil-dev source-sha256=7783c47de325685bae54354d7d32956f9615735fc4dbf6d44e643a80e58d2f0f -->
# phil/series-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/series-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/series-bundle)

**Publiez articles, tutoriels ou leçons en série : entrées et saisons ordonnées, précédent et suivant, progression du
lecteur, entrées ouvertes par date, à tour de rôle ou au compte-gouttes.**

phil/series-bundle donne à une application Symfony les séries d'un blogue, d'un balado ou d'un cours : une suite
d'articles, un tutoriel en plusieurs parties, un cours livré semaine après semaine. Une série tient des entrées dans un
ordre de lecture, chacune pointant une cible que l'application nomme par un type et un identifiant — un article, une
leçon, un épisode —, avec le titre qu'elle avait, gardé pour la table des matières. Une cible paraît une fois dans une
série, et dans autant de séries que l'application le veut, chacune avec sa place. L'ordre se dit par « avant » et
« après », jamais par un numéro saisi : les places vont de 1 sans trou. Une série peut avoir des saisons — parties,
modules, volumes —, et alors chaque entrée est dans l'une d'elles.

Il sert à toute application Symfony qui publie par parties et dont les lecteurs reviennent : la table des matières, les
liens vers l'entrée précédente et la suivante, le statut de la série (en cours, en pause, terminée) et la date à
laquelle la prochaine entrée est attendue d'après le rythme qu'elle annonce. Pour un cours, il garde la progression de
chaque membre : les entrées lues, la prochaine à lire, la part lue, et les entrées encore verrouillées, ouvertes à leur
propre date, une fois la précédente lue, ou au compte-gouttes, un nombre de jours après le début du membre. Lire la
dernière entrée envoie un événement qu'un certificat peut écouter. Le bundle ne lit jamais les cibles : qui peut voir une
série, et ce qu'un membre a payé, restent à l'application.

C'est un bundle Symfony sur Doctrine ORM. Il vérifie chaque valeur là où elle entre, borne chaque série, envoie des
événements qui ne portent que des identifiants, et écrit les données structurées de schema.org d'une série et de ses
entrées. Les membres sont des identifiants stables, jamais des adresses courriel ; l'export de la lecture d'un membre
répond à une demande d'accès, et son effacement à une demande d'effacement.

## État

| Partie | État |
|---|---|
| `SeriesCatalog` : des séries avec un titre, un statut, un rythme et une façon d'ouvrir leurs entrées | Implémenté et testé |
| `SeriesSeasons`, `SeriesEntries` : saisons et entrées ordonnées par avant et après, une cible une fois par série | Implémenté et testé |
| `SeriesNavigation` : table des matières, précédent et suivant, les séries d'une cible, la prochaine entrée attendue | Implémenté et testé |
| `ReadingTracker` : débuts, lectures comptées dans chaque série, progression, entrées ouvertes par date, à tour de rôle ou au compte-gouttes | Implémenté et testé |
| `ReaderPrivacy` : export et effacement d'un membre ; `SeriesPrivacy` pour phil/privacy-bundle | Implémenté et testé |
| `NotifySeriesFollowers` : les abonnés d'une série avisés de chaque nouvelle entrée par phil/follow-bundle | Implémenté et testé |
| `SeriesJsonLd` : `CreativeWorkSeries` et `isPartOf` de schema.org | Implémenté et testé |
| `DoctrineSeriesRepository`, `InMemorySeriesRepository` | Implémenté et testé, sur SQLite |
| Gabarits Twig de la table des matières, avec la progression du lecteur, et de précédente et suivante, en anglais et en français | Implémenté et testé |
| Contrôleurs | Non écrit : l'application affiche les gabarits depuis ses propres contrôleurs |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'activation du bundle, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Séries et entrées](doc/fr/series-and-entries.md) | Séries, saisons, entrées, leur ordre, la table des matières et les données structurées. |
| [Lecture et progression](doc/fr/reading-and-progress.md) | Lectures, progression, les façons d'ouvrir les entrées, export et effacement, abonnés. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig de la table des matières et de précédente et suivante, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les événements, le magasin, et ce que l'application ajoute. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\SeriesBundle\PhilSeriesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_series.yaml
phil_series:
    target_types: [article, lesson]
```

```php
$series = $catalog->create('Linear algebra', 'P1W', Unlock::Drip, 'P1W');
$entries->add($series->id(), new Target('lesson', '42'), 'Vectors');
$reading->markRead($memberId, new Target('lesson', '42'));
$progress = $reading->progress($memberId, $series->id()); // ->percent(), ->next, ->entries
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou une version plus
récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
