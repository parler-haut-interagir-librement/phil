<!-- phil-dev source-sha256=028590b6c3ab0782c77f6b5d40469812f0b0e165f1c5f90eb939e48a96a6bd88 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/translation-ui` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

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
  `PageTranslations`.
- `SegmentChanged`, émis après chaque changement. Un écouteur en erreur est consigné, et le changement reste.
- Les pages dessinées avec les recettes de `phil/ux-kit-bundle`, avec leurs textes en anglais et en français.
