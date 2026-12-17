<!-- phil-dev source-sha256=42949595253575786ee6998b38aead8a10d0da9d7af8387e29eed8c58506e9b4 -->
# phil/field-layout

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/field-layout/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/field-layout)

**Disposez les formulaires d'édition en onglets et en rangées de quarts de largeur, avec des textes propres à chaque
emplacement et des conditions d'affichage et de verrouillage que le serveur impose à chaque soumission.**

phil/field-layout décrit la mise en page d'un formulaire d'édition, à part des champs eux-mêmes : des onglets, des
rangées de quatre quarts, un libellé, des instructions, un conseil et un avertissement pour chaque emplacement, et les
conditions dans lesquelles un emplacement est affiché et modifiable. Un champ peut être placé deux fois, chaque
emplacement sous sa propre poignée ; un ensemble d'emplacements — une adresse — peut être importé plusieurs fois, chaque
fois sous un préfixe.

La mise en page est déclarée par des attributs PHP sur une classe, ou par une définition en tableaux, comme la donne un
fichier YAML ou JSON. Les conditions sont des règles du sous-ensemble JsonLogic de `phil/form-logic`, vérifiées à la
construction de la mise en page : une condition lit seulement les poignées placées avant elle et les variables de
contexte que la mise en page déclare, comme le fait que la personne qui édite soit du personnel, si bien qu'une seule
passe dans l'ordre de lecture décide de chaque emplacement.

Le navigateur peut rejouer les conditions pour afficher, masquer et verrouiller les champs pendant que le formulaire se
remplit ; le serveur décide de nouveau de tout ce que le navigateur a envoyé. `LayoutJudge` donne l'état de chaque
emplacement — modifiable, en lecture seule ou masqué — ainsi que les valeurs à valider et à écrire : un emplacement
masqué n'est ni validé ni écrit, sauf s'il est toujours sauvegardé, et un emplacement en lecture seule garde sa valeur
enregistrée, quoi qu'on ait soumis.

C'est une bibliothèque PHP simple, qui repose sur `phil/form-logic`.

## État

| Partie | État |
|---|---|
| Onglets, emplacements, largeurs en quarts, rangées, textes par emplacement, un champ placé deux fois | Implémenté et testé |
| Ensembles de champs importés sous un préfixe, leurs conditions renommées | Implémenté et testé |
| La définition en tableaux, lue strictement et avec des bornes, puis réécrite | Implémenté, testé et soumis au fuzzing |
| La mise en page déclarée par des attributs | Implémenté et testé |
| Conditions pour afficher et pour modifier un emplacement, leur ordre de lecture, leurs types | Implémenté et testé |
| La décision du serveur sur une soumission | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Mises en page](doc/fr/layouts.md) | Onglets, emplacements, largeurs, textes, poignées, ensembles de champs, attributs et définition en tableaux. |
| [Conditions et soumissions](doc/fr/conditions.md) | Afficher et verrouiller des emplacements, le contexte, l'ordre de lecture, le navigateur et la décision du serveur. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzzing et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/field-layout
```

```php
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\LayoutJudge;

$layout = new ArrayLayoutReader()->read([
    'context' => ['is_staff'],
    'tabs' => [
        ['name' => 'general', 'label' => 'General', 'fields' => [
            ['field' => 'title', 'tip' => 'Shown in the catalogue.'],
            ['field' => 'price', 'width' => 2, 'editable_when' => ['var' => 'is_staff']],
            ['field' => 'has_prerequisite', 'width' => 2],
            ['field' => 'prerequisite', 'visible_when' => ['var' => 'has_prerequisite']],
        ]],
    ],
]);

$decision = new LayoutJudge()->judge($layout, $submitted, $stored, ['is_staff' => $isStaff]);
$decision->validated(); // the handles to validate
$decision->values;      // the values to write, nothing else
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
