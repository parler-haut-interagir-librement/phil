<!-- phil-dev source-sha256=25c68b4b2b4c7937272ecc52ab7bd914cf8797c0531972c8f092c455cec6020d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/measurement-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.4-alpha.

### Corrigé

- Une mesure montrée après conversion et renvoyée sans changement garde sa valeur exacte : elle était relue depuis les
  six décimales montrées, donc enregistrer un formulaire changeait un poids que personne n'avait touché.
- Les deux champs de `MeasurementType` ont une étiquette, en anglais et en français, dans un groupe qui porte le nom de
  la mesure : un lecteur d'écran ne leur donnait aucun nom. Les étiquettes sont visibles ; un thème de formulaire peut
  les cacher, pas les retirer.

## 0.2.3-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.1-alpha - 2026-12-02

### Modifié

- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont `format_measurement` et
  `preferred_units` suivent la locale quand on ne leur en donne aucune, est toujours là pour rendre sa locale à la page
  après une sous-requête. La locale par défaut de PHP ne sert plus qu'à une application qui désactive le traducteur.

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
