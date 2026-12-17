<!-- phil-dev source-sha256=a986ffb2d55fd5040438ae13fba51b998fccd0fd4c995e49412f23ef625b9b07 -->
# phil/landing-pages

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/landing-pages/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/landing-pages)

**Des pages d'atterrissage pour une campagne ou un lancement, composées de sections prêtes dans le thème du site.**

phil/landing-pages est une bibliothèque PHP.

L'administration compose une page de sections prêtes — un héros, des témoignages, des avantages, un appel à l'action,
des questions fréquentes et un formulaire du site — dans l'ordre qu'elle choisit. Il n'y a pas de mise en page libre :
les sections prennent le thème du site, son affichage mobile et son accessibilité, et la page ne pèse pas plus qu'un
contenu ordinaire, sans script à elle.

Une page a une adresse, un titre et une description ; elle peut être publiée à un moment fixé et expirer à un autre,
en renvoyant ses visiteurs ailleurs ou en répondant qu'elle n'existe plus. Une page envoyée seulement par courriel
reste hors des moteurs de recherche. Une page est gardée et échangée en JSON, lue dans des limites qui refusent tout le
reste, et écrite en HTML simple pour la mise en page du site.

## État

| Partie | État |
|---|---|
| Les sections : héros, preuves, avantages, appel à l'action, questions et formulaire | Implémenté |
| `LandingPage` : adresse, titre, description, sections dans n'importe quel ordre, calendrier, noindex, adresse après expiration, campagne | Implémenté |
| `Schedule` : publication et expiration | Implémenté |
| `LandingPageJson` : lecture et écriture d'une page en JSON dans les `Limits` | Implémenté |
| `LandingPageResolver` : montrée, introuvable, disparue ou renvoyée, selon le calendrier ; aperçu pour l'administration | Implémenté |
| `LandingPageRenderer` : HTML simple aux classes du thème, l'en-tête et l'en-tête de réponse `X-Robots-Tag` | Implémenté |
| Une structure verrouillée qu'impose un gabarit, de `phil/content-templates` | Prévu |
| Les sections en blocs de `phil/page-builder`, et l'expiration par `phil/content-expiry` | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Utilisation](doc/fr/usage.md) | Les sections, la page, le calendrier, le format JSON, les limites, le résolveur et le rendu. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/landing-pages
```

```php
use Phil\LandingPages\{LandingPageJson, LandingPageResolver};
use Phil\LandingPages\Rendering\LandingPageRenderer;

// When the administration saves a page:
$store->save(new LandingPageJson()->decode($request->getContent()));

// When a visitor opens /p/{slug}:
$resolution = new LandingPageResolver($store, $clock)->resolve($slug);

if (null !== $resolution->page) {
    $rendered = new LandingPageRenderer($forms)->render($resolution->page);
    // Put $rendered->body in the content block of the layout, $rendered->head in its head, and send $rendered->headers.
}
```

## Prérequis

PHP 8.5 ou une version plus récente, et une horloge PSR-20 comme `symfony/clock`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
