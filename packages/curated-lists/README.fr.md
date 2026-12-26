<!-- phil-dev source-sha256=65a106a762e4ea84783fb25ce36c84a620e1bfaf5bedd7129dcbe3b40c1ef2ae -->
# phil/curated-lists

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/curated-lists/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/curated-lists)

**Des listes de contenus de toute sorte, choisis à la main et annotés : des livres pour une première campagne, les
articles à lire avant une conférence, les meilleurs jeux d'une année ; privées, fermées ou ouvertes aux contributions,
classées ou non, exportées en Markdown ou en OPML.**

phil/curated-lists tient, pour chaque membre, jusqu'à deux cents **listes** de contenus de l'application. Une liste a
un titre, une description et jusqu'à 1 000 **entrées** ; chaque entrée pointe vers un élément — un jeu, un livre, un
article, un événement, tout type que l'application nomme — et porte la **note** que son curateur a écrite à côté.
L'élément est pointé, jamais copié : un même élément figure dans autant de listes qu'il en faut, et les listes qui le
contiennent se montrent sur sa page.

Une liste est **privée**, vue de ses seuls curateurs ; **fermée**, vue de tous et remplie par ses curateurs ; ou
**ouverte**, vue de tous et remplie par tout membre qu'accepte la règle de contribution de l'application — seuls ses
curateurs tant que l'application n'en branche aucune. Ses
**curateurs** sont son propriétaire et jusqu'à vingt collaborateurs qu'il invite. Une liste peut être **classée** : son
ordre est alors un rang, numéroté dans un export ; toute liste garde l'ordre que ses curateurs lui donnent.

- Le propriétaire modifie une liste et invite ou retire des collaborateurs ; le membre invité accepte ou décline,
  et un collaborateur peut partir.
- Un curateur ajoute, annote, déplace et retire toute entrée ; un contributeur d'une liste ouverte ne modifie et ne
  retire que les entrées qu'il a ajoutées.
- Une liste privée dont le membre n'est pas curateur se lit comme une liste qui n'existe pas.
- Une liste s'exporte en document CommonMark, comme se lit une liste « awesome » sur une forge, ou en plan OPML 2.0,
  chaque texte échappé.

C'est une bibliothèque PHP sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les listes vivent dans un magasin
derrière une seule interface : en mémoire pour les tests et les scripts, ou dans quatre tables par Doctrine DBAL, où
deux requêtes simultanées ne dépassent jamais une borne ni ne mettent deux fois un élément sur une liste. Elle ne garde
aucun état entre deux appels et tourne dans un worker. Les pages et les libellés des éléments reviennent à
l'application ou à un bundle.

## État

| Partie | État |
|---|---|
| Listes d'un membre : titre, description, privée, fermée ou ouverte, classée ou non ; deux cents par membre | Implémenté et testé |
| Collaborateurs : vingt par liste, invités par le propriétaire, une fois qu'ils acceptent, libres de partir | Implémenté et testé |
| Entrées vers tout élément, avec une note ; une fois par liste, 1 000 par liste ; déplacées, annotées, retirées | Implémenté et testé |
| Listes ouvertes remplies selon la règle de contribution de l'application, refusées à tous sauf aux curateurs sans règle ; chaque contributeur garde ses entrées | Implémenté et testé |
| Les listes qui contiennent un élément, telles que le lecteur peut les voir | Implémenté et testé |
| Exports Markdown et OPML, chaque texte échappé, avec une cible de fuzz | Implémenté et testé |
| Une liste lue strictement depuis un tableau, avec une cible de fuzz | Implémenté et testé |
| Événements aux seuls identifiants ; export des données d'un membre ; oubli d'un membre ou d'un élément | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Magasin Doctrine DBAL, son schéma, les bornes tenues sous des requêtes simultanées (SQLite, MySQL, PostgreSQL) | Implémenté et testé |
| Un bundle Symfony : pages, effacement d'un compte | [phil/curated-lists-bundle](https://github.com/parler-haut-interagir-librement/curated-lists-bundle) |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Listes](doc/fr/lists.md) | Ce que contiennent une liste et une entrée, qui voit et remplit une liste, ses bornes, et le format d'un formulaire ou d'une API. |
| [Intégrer une fonctionnalité](doc/fr/integrating.md) | La page d'un élément, une liste ouverte et sa règle, les exports, les données d'un membre et l'effacement d'un contenu. |
| [Stockage](doc/fr/storage.md) | Les magasins en mémoire et sur Doctrine DBAL, leurs tables, et les bornes sous des requêtes simultanées. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, événements et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, ses cibles de fuzz et son banc, et comment tester du code qui lit des listes. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/curated-lists
```

```php
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Symfony\Component\Clock\NativeClock;

$lists = new CuratedLists(new InMemoryCuratedListsStore(), new NativeClock());

$best = $lists->create('member-7', ListDefinition::fromArray([
    'title' => 'Best games of 2026',
    'access' => 'closed',
    'ranked' => true,
]));
$lists->add('member-7', $best->id, new ItemRef('game', '1817'), 'Long, and worth every hour.');
$lists->add('member-7', $best->id, new ItemRef('game', '2201'));

$lists->entries(null, $best->id);                            // two entries, in their order
$lists->listsContaining(null, new ItemRef('game', '1817'));  // [$best]
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-uri` ; `doctrine/dbal` 4.6 ou plus récent pour le
magasin en base.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
