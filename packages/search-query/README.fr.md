<!-- phil-dev source-sha256=f791b197f29c30ea06f4da64e42750bf3f9d96c4cadd2ca5224320f779fdc016 -->
# phil/search-query

**Lire ce que les gens tapent dans une boîte de recherche : mots, phrases, exclusions et filtres que vous déclarez, avec la place de chaque erreur.**

phil/search-query est une bibliothèque PHP ordinaire. Elle transforme `dice "solo game" -kids type:page,news
date:>=2026` en mots, en phrases et en filtres que votre moteur de recherche peut employer. Elle ne cherche rien
elle-même et n'écrit aucun SQL.

- **Tout texte est accepté** : un texte tapé ne lance jamais d'exception. Ce qui ne peut pas être lu est laissé de côté,
  et le reste est gardé.
- **Chaque erreur a sa place** : un problème dit ce qui ne va pas et où, dans les unités que compte un navigateur,
  pour que le curseur tombe sur le bon caractère, accents et émojis compris. Son message existe en anglais et en
  français.
- **Toutes, au moins une, aucune** : `tag:a tag:b`, `tag:a,b` et `-tag:a`, donnés ensemble pour chaque champ.
- **Vos champs seulement** : un nom que vous n'avez pas déclaré reste un mot, donc `12:30` et `https://example.org` se
  trouvent encore.
- **Bornée** : un texte coûte ce que ses limites permettent, jamais ce qu'il demande.

**Écrit, pas encore testé.** Le code est complet pour sa première version ; ses tests restent à écrire.

## État

| Partie | État |
|---|---|
| Mots, phrases, exclusions | Écrit, pas testé |
| Champs : texte, choix, oui ou non, nombre, date, chemin | Écrit, pas testé |
| Étiquettes entre crochets, `[level>5]` | Écrit, pas testé |
| Problèmes avec leur place, en anglais et en français | Écrit, pas testé |
| Une requête réécrite en texte | Écrit, pas testé |
| `OR` entre les mots, groupes entre parenthèses, jokers | Pas pris en charge |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les traductions. |
| [Syntaxe](doc/fr/syntax.md) | Ce que les gens peuvent taper, et comment c'est lu. |
| [Utilisation](doc/fr/usage.md) | Déclarer des champs, lire une requête, montrer ses problèmes, les liens qui la changent, les bornes. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/search-query
```

```php
use Phil\SearchQuery\Field;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;

$parser = new QueryParser(new Syntax([
    Field::text('tag')->named('étiquette'),
    Field::choice('type', ['page', 'news']),
    Field::date('date'),
]));

$query = $parser->parse('dice "solo game" -kids type:page,news date:>=2026');

foreach ($query->texts() as $text) {
    // $text->text, $text->phrase, $text->excluded
}

$types = $query->selection('type'); // $types->all, $types->any, $types->none

foreach ($query->problems as $problem) {
    // $problem->message(), $problem->span->utf16Offset
}
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
