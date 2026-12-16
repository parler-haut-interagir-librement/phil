<!-- phil-dev source-sha256=68253579a7ee97b27c1a578779397fbd28d8108b3f4e56e3e6bf9402e07c9a25 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/field-layout-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` et `symfony/security-core` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent
  les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form`
  `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilFieldLayoutBundle` et sa configuration `phil_field_layout` : `layouts` de fichiers YAML ou JSON et de classes
  déclarées par attributs, `permissions` accordées par Symfony Security, le pool de `cache` des fichiers décodés et
  `max_definition_bytes`.
- `Layouts`, chaque mise en page de chaque source par nom, gardée le temps d'une requête et oubliée par `kernel.reset` ;
  les sources `FileLayoutSource`, avec le cache des définitions décodées sous leur chemin, leur taille et leur date de
  modification, et `ClassLayoutSource` ; `LayoutSourceInterface` pour les sources propres à l'application.
- `FieldLayoutType` : un enfant par placement nommé par sa poignée, le libellé, la consigne, l'astuce et l'avertissement
  de son placement, la mise en page jugée au serveur avant qu'un enfant lise la requête — un placement caché ni lu, ni
  validé, ni écrit sauf s'il est toujours enregistré, un placement en lecture seule gardant sa valeur stockée, une
  poignée absente gardant sa valeur sauf une case à cocher et un choix multiple — avec les valeurs lues comme le
  navigateur les lit.
- Les variables de contexte de `LayoutContext` : l'option `context` du formulaire, puis les permissions et les
  fournisseurs de `ContextProviderInterface`, puis `null`, chacune un scalaire, `null` ou une liste de ceux-ci.
- `BrowserRules` : les conditions comme étapes du contrôleur de logique de `phil/form-logic`, l'éditabilité comme
  variables calculées `@editable:<handle>`, le contexte écrit dedans.
- Le thème de formulaire : onglets en fieldsets, rangées de quarts, astuces et avertissements décrivant le widget,
  widgets en lecture seule marqués `readonly` et `aria-readonly`.
- Le contrôleur de verrouillage `phil--field-layout-bundle--lock` : placements en lecture seule verrouillés avec leur
  valeur stockée à mesure que le formulaire se remplit.
- `phil:field-layout:lint`, qui vérifie chaque mise en page de chaque source.
- Un banc des chemins de la page d'édition et la cible de fuzz `layout-file`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
