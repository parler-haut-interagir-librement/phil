<!-- phil-dev source-sha256=a7d3b3f8f0e83f124babe126ce054627e4163ed1076285c390282bc6324ae46d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/translation-ui` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Accepte `phil/translation-memory` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3 : les prix, les
  devises et les pourcentages qui diffèrent de la source sont signalés avec les autres contrôles.

## 0.1.0-alpha - 2026-12-29

### Ajouté

- `DocumentProvider` et `SiteDocument` : les contenus de l'application à traduire.
- La liste des contenus avec l'avancement de chaque langue, et un contenu avec jusqu'à trois langues côte à côte.
- La page d'un texte : la traduction, les autres langues, le glossaire, la mémoire et les vérifications. Une décision
  prise sur un texte qui a changé depuis son affichage est refusée.
- L'aperçu d'un contenu, avec le texte surligné et un lien à côté de chaque texte.
- `ReviewQueue` : les textes qui attendent quelqu'un dans une langue, de tous les contenus. Les textes lus dans une autre
  langue que celle demandée ont leur liste, et ceux restés identiques à leur source aussi ; un texte gardé identique
  exprès se distingue.
- `PublicationReport` : les contenus qui ne se lisent pas en entier dans une langue, avant leur publication. Il ne donne
  aucun avis juridique.
- Les messages du site, traduits sur les mêmes pages : `phil:translation-ui:import-messages` et
  `phil:translation-ui:export-messages` lisent et écrivent leurs fichiers de catalogue.
- `PluralPreview` : ce qu'un message donne pour des nombres choisis, décimales et 1,0 comprises.
- Les liens vers les traductions dans les pages du site, seulement pour la personne qui les a demandés, et
  `PageTranslations`. Les fragments mis en cache par Twig sont dessinés de nouveau pour cette personne, et
  `PageModeCache` fait de même pour votre propre cache. Retirer les caractères invisibles autour d'un texte ne fait
  jamais une adresse, une balise ou un style qui n'a pas été contrôlé, et les chevrons d'un attribut restent échappés,
  dans un `<noscript>` aussi. Le temps que prend ce retrait suit la longueur du texte, quel que soit le nombre de ces
  caractères.
- `SegmentChanged`, émis après chaque changement. Un écouteur en erreur est consigné, et le changement reste.
- Les pages dessinées avec les recettes de `phil/ux-kit-bundle`, avec leurs textes en anglais et en français.
- La recette Flex `recipe/0.1` : la configuration et les routes, en commentaire jusqu'à ce que l'application ait sa
  `TranslationPolicy`.
