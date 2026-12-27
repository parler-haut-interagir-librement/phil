<!-- phil-dev source-sha256=8d9194304a47cb081378303a295dc917eb75a3f72a0132fb126ae516f207acef -->
# phil/custom-fields

**Laissez les administrateurs ajouter des champs aux enregistrements sans code : valeurs typées, trousses par catégorie, champs internes, protégés par permission ou secrets, et formules sûres.**

phil/custom-fields est une bibliothèque PHP simple. Une application décrit les champs supplémentaires d'un genre
d'enregistrement — un cours, un apprenant, un produit, un événement — sous forme de données que ses administrateurs
modifient ; la bibliothèque vérifie ce que les gens saisissent, calcule les formules et décide qui voit chaque valeur.
Les valeurs vont dans une colonne JSON ; les définitions vont dans une autre, ou dans un fichier.

- **Neuf types** : texte d'une ligne et texte long, nombres entiers et décimaux, booléens, dates, un choix ou
  plusieurs, et formules. Chaque type a ses bornes (longueur, valeur, date, nombre de choix) et une valeur par défaut,
  toutes deux vérifiées à la construction du champ.
- **Des trousses par catégorie** : une trousse regroupe des champs qui s'appliquent ensemble, automatiquement aux
  enregistrements des catégories qu'elle nomme (et des catégories en dessous, telles que l'application les transmet),
  ou sur demande à n'importe quel enregistrement. Une clé apportée deux fois est refusée, en nommant la trousse.
- **Qui voit quoi** : un champ est public, interne (le personnel seulement, jamais dans une page publique, un flux ou
  une exportation), réservé à une permission, ou secret — écrit par le personnel, jamais relu, gardé à part des autres
  valeurs pour un stockage chiffré.
- **Des formules sûres** : arithmétique, comparaisons, `and`, `or`, `not`, `if`, `min`, `max`, `round`, `coalesce`, et
  les agrégats `sum`, `avg`, `min`, `max` et `count` des enregistrements liés. Une formule n'exécute aucun code, ne lit
  que des nombres et des booléens, est bornée en taille et en profondeur, ne dépend jamais d'elle-même et ne montre
  jamais une valeur à des gens qui ne peuvent pas voir l'une des valeurs qu'elle lit.
- **Des décimaux exacts** : un décimal est gardé sous forme de chaîne avec exactement son nombre de décimales, de sorte
  que `12.50` reste `12.50`.
- **Sûr en mode worker et rapide** : le validateur ne garde rien entre les appels ; un enregistrement de cent champs
  avec vingt formules enchaînées se valide en environ 0,2 ms, et en environ 1,2 ms avec les agrégats de mille
  enregistrements liés.
- **JSON versionné** : les ensembles de champs et les trousses s'encodent en JSON avec leur version ; le décodage
  vérifie chaque membre, dans une limite de taille et de profondeur.

## État

| Partie | État |
|---|---|
| Les champs, leurs types, leurs bornes et leurs valeurs par défaut | Implémenté et testé |
| Les ensembles de champs, les relations et l'ordre des formules | Implémenté et testé |
| Les conditions entre champs, les champs dépréciés | Implémenté et testé |
| Les trousses appliquées par catégorie ou sur demande | Implémenté et testé |
| La validation, les enregistrements, les valeurs stockées et les secrets | Implémenté et testé |
| La visibilité et les publics | Implémenté et testé |
| Le langage des formules | Implémenté, testé et soumis au fuzzing |
| Le codec JSON des ensembles de champs et des trousses | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier ensemble de champs. |
| [Champs](doc/fr/fields.md) | Les types, leurs bornes et leurs valeurs par défaut, et la lecture des valeurs saisies. |
| [Trousses](doc/fr/kits.md) | Les trousses par catégorie et sur demande, et l'ensemble de champs d'un enregistrement. |
| [Visibilité](doc/fr/visibility.md) | Les champs publics, internes, réservés et secrets, les publics et les permissions. |
| [Formules](doc/fr/formulas.md) | Le langage des formules, les enregistrements liés, et ce qu'une formule peut lire. |
| [Stockage](doc/fr/storage.md) | Les valeurs stockées, les secrets, et le codec JSON des définitions. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/custom-fields
```

```php
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Visibility;

$fields = new FieldSet([
    new Field('hours', FieldType::Decimal, 'Training hours', required: true, min: 0, scale: 1),
    new Field('level', FieldType::Choice, 'Level', choices: ['Beginner', 'Advanced'], default: 'Beginner'),
    new Field('rate', FieldType::Decimal, 'Hourly cost', visibility: Visibility::Internal),
    new Field('cost', FieldType::Formula, 'Cost', formula: 'hours * rate', visibility: Visibility::Internal),
]);

$validation = new Validator()->validate($fields, $request->request->all('fields'));

if (!$validation->isValid()) {
    return $form->showErrors($validation->violations);
}

$record = $validation->record();
$course->setFields($record->stored());   // ['hours' => '7.5', 'level' => 'Beginner', 'rate' => '80.00']
$record->get('cost');                    // 600.0
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
