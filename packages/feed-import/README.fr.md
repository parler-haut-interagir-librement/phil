<!-- phil-dev source-sha256=e28fe5e0046d9abe4a9c9b5cffc6867525f80657aa8d5b21cccdacf2a823be26 -->
# phil/feed-import

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/feed-import/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/feed-import)

**Suivez les fils RSS et Atom d'autres sites : chaque nouvelle entrée devient un brouillon avec sa source et son lien
canonique, son HTML purifié, des lectures espacées, les concentrateurs WebSub repérés.**

phil/feed-import est une bibliothèque PHP ordinaire. Elle lit les fils RSS 2.0, RSS 1.0 et Atom 1.0 de façon stricte et
bornée, par `phil/safe-http`, et dit ce qui est nouveau ou modifié depuis la dernière lecture. Chaque nouvelle entrée
en sort comme un brouillon neutre — sa source, sa clé, son lien canonique vers l'original, son titre en texte brut, son
résumé et son contenu en HTML purifié par `phil/markup`, chaque adresse rendue absolue — que l'application transforme
en son propre contenu : un message d'un espace, un article, un lien.

Un fil est une fenêtre sur les dernières entrées : une entrée vue une fois n'est jamais importée deux fois, une entrée
qui quitte le fil n'est pas supprimée, et une entrée que le fil modifie est signalée. Les lectures sont conditionnelles
(`ETag`, `Last-Modified`), espacées quand un fil ne change pas ou échoue, et retenues quand un serveur le demande par
`Retry-After`. Un fil qui annonce un concentrateur WebSub le dit, et un fil que le concentrateur pousse est importé sans
requête. La découverte de fils liste les fils qu'une page annonce, pour qu'une personne choisisse. La page derrière le
lien d'une entrée n'est jamais récupérée : la bibliothèque importe ce que l'auteur a publié dans le fil, et renvoie au
reste par un lien.

## État

| Partie | État |
|---|---|
| `Feed\FeedReader`, `ReaderLimits`, `Feed`, `FeedEntry`, `Enclosure`, `RejectedEntry` | Implémenté et testé |
| `Source\FeedSource`, `FeedFetcher`, `HttpFeedFetcher`, `FetchValidators`, `Fetched` | Implémenté et testé |
| `Html\EntryHtml`, `ImagePolicy` | Implémenté et testé |
| `FeedImporter`, `ImportRules`, `ImportOutcome`, `EntryDraft`, `WebSubHint` | Implémenté et testé |
| `State\SourceState`, `SourceStateStore`, `RefreshPolicy` | Implémenté et testé |
| `Discovery\FeedDiscovery`, `FeedLocator`, `DiscoveredFeed` | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Lire des fils](doc/fr/reading.md) | Ce que le lecteur accepte et refuse, ce qu'il prend de chaque entrée, ses bornes. |
| [Importer](doc/fr/importing.md) | Les sources, les lectures conditionnelles, les entrées nouvelles et modifiées, les règles, le HTML, les échecs et la politique de rafraîchissement, WebSub. |
| [Découverte](doc/fr/discovery.md) | Trouver les fils derrière une adresse qu'une personne donne. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, et l'adaptateur qui écrit les brouillons dans le contenu de l'application. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/feed-import
```

```php
use Phil\FeedImport\FeedImporter;
use Phil\FeedImport\Html\EntryHtml;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\HttpFeedFetcher;
use Phil\Markup\Adapter\SanitizerPurifier;
use Symfony\Component\Clock\NativeClock;

$importer = new FeedImporter(HttpFeedFetcher::create(), $stateStore, new EntryHtml(SanitizerPurifier::defaultPolicies()), new NativeClock());
$outcome = $importer->refresh(FeedSource::of('space-42-news', 'https://news.example.org/feed.xml'));

foreach ($outcome->added as $draft) {
    // $draft->link: the original; $draft->title; $draft->bodyHtml(): purified HTML
}
```

`$stateStore` implémente le port de stockage de la bibliothèque, `State\SourceStateStore` ; la bibliothèque elle-même ne
garde rien entre deux requêtes.

## Prérequis

PHP 8.5 ou une version plus récente, avec `dom`, `libxml` et `mbstring` ; `phil/markup`, `phil/safe-http` et
`phil/url`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
