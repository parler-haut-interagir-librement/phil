<!-- phil-dev source-sha256=93c604f6fcafdf4bad41cf9de6b4c69387aeb4a1f4269c25a6c6c0350ebeae77 -->
# phil/credits

**La page des crédits d'une œuvre : contributeurs, rôles MARC, ordre, œuvres utilisées et droits, en HTML accessible et
dans les métadonnées d'un EPUB, d'un PDF et de schema.org.**

phil/credits est une bibliothèque PHP.

**Un crédit n'est pas une licence.** La mention d'une photo, telle que son auteur la demande, est gardée à part des
conditions de sa réutilisation. Le crédit est publié même quand personne n'a encore confirmé les conditions, et la
rédaction retrouve ce qui reste à demander.

**Des rôles que d'autres logiciels lisent.** Un rôle vient du vocabulaire MARC de la Bibliothèque du Congrès, celui
d'EPUB, ou a ses propres mots, comme « Tests de jeu ». La bibliothèque a les rôles en anglais et en français.

**L'ordre que vous choisissez.** Les groupes et les noms qu'ils contiennent restent dans l'ordre donné, comme sur une
page imprimée.

**Une source, quatre formes.** Les mêmes crédits font une page HTML accessible, les métadonnées d'un EPUB, l'auteur d'un
PDF et les propriétés schema.org de la page.

**L'IA est déclarée, jamais créditée.** La page dit ce que chaque partie de l'œuvre doit à l'IA générative, d'après
`phil/creation-disclosure`. Aucun rôle ne fait d'une IA un auteur.

La bibliothèque ne range rien : l'application garde les crédits en JSON à côté de l'œuvre.

## État

**Alpha.** Le paquet est complet et testé ; son API peut encore changer avant la 1.0.

| Partie | État |
|---|---|
| Les contributeurs, les rôles, les groupes et leur ordre | Fait |
| Les œuvres utilisées, les droits et les conditions à confirmer | Fait |
| La page HTML, en anglais et en français | Fait |
| EPUB, PDF et schema.org | Fait |
| Les traducteurs de `phil/translation-bundle` | Fait |
| La forme rangée, en JSON | Fait |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Écrire les crédits](doc/fr/writing.md) | Les contributeurs, les rôles, les groupes, les œuvres utilisées, les droits et l'IA. |
| [Publier les crédits](doc/fr/publishing.md) | La page HTML, EPUB, PDF, schema.org et la forme rangée. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Lancer les tests, et ce qu'ils couvrent. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/credits
```

```php
use Phil\Credits\{Contributor, Credit, CreditGroup, Credits, Relator, Rights, StandardGroup, Terms};
use Phil\Credits\Export\HtmlCredits;

$credits = Credits::of(Rights::reserved('Ann Writer', 2027))
    ->withGroup(CreditGroup::standard(StandardGroup::Writing, [
        Credit::of(Contributor::person('Ann Writer', 'Writer, Ann'), [Relator::Author]),
    ]))
    ->withGroup(CreditGroup::standard(StandardGroup::Illustration, [
        Credit::of(Contributor::person('Léo Trait'), [Relator::Illustrator, Relator::Cartographer]),
    ]));

echo new HtmlCredits(Terms::forLocale('en'))->render($credits);
```

## Prérequis

PHP 8.5 ou une version plus récente, avec les extensions JSON, mbstring et URI ; `phil/creation-disclosure` 0.1.1 et
`symfony/polyfill-intl-normalizer` 1.43.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
