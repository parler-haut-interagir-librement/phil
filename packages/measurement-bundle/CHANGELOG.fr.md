<!-- phil-dev source-sha256=3dd88a90dc030411ab3ea6d1930301747bac3fc509af6d3ad9c53d615f47d918 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/measurement-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- `format_measurement` sans locale, et `preferred_units` sans région, suivent la locale courante du `LocaleSwitcher` de
  Symfony, et la locale par défaut de PHP seulement sans lui : une sous-requête dans une autre langue, qui laisse
  derrière elle la locale par défaut de PHP, ne change plus la langue ni les unités du reste de la page.
  `symfony/translation-contracts` est exigé.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `Measurement` est associée à `phil_measurement`, de sorte que son `#[ORM\Column]` ne nomme aucun
  type : le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après
  celui de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde. L'association attend
  `phil_measurement.doctrine_type`, puisque le bundle enregistre le type au démarrage du noyau.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `PhilMeasurementBundle` et sa configuration `phil_measurement` : les unités et les familles ajoutées à celles de la
  bibliothèque, l'unité de chaque canal de vente, vérifiée à la construction du conteneur, et les services du registre,
  des canaux, des préférences CLDR et du formateur.
- `MeasurementType`, le type de formulaire d'une valeur lue dans la locale de la requête, jamais comme un nombre à
  virgule flottante, et une unité offerte par famille, par liste ou seule, qui commence sur l'unité d'un canal.
- `MeasurementRange` et `MeasurementUnit`, les contraintes sur les bornes, la famille et l'unité d'une mesure, avec
  leurs messages en anglais et en français.
- Les filtres Twig `format_measurement`, `measurement_in_channel` et `preferred_units`.
- `phil_measurement`, le type de colonne Doctrine d'une mesure sous la forme de son texte exact, relu par le registre de
  l'application.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
