<!-- phil-dev source-sha256=68d332cca4ee8d6037b41265c79d78f061fc61667a98378aeb1a0a0a1fee0aeb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/rector` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public
du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## NEXT - YYYY-MM-DD

### Ajouté

- `PhilSetList` : les jeux de règles à passer à Rector. `COMPOSER_BASED` contient tous les paquets, et chaque règle ne
  s'applique qu'à partir de la version qu'elle vise.
- Les règles de `phil/ddd-bundle` : les noms des types passés dans `phil/ddd`, et les attributs qui ont remplacé les
  interfaces des *handlers*.
- Les règles de `phil/commerce-consignment-bundle`, `phil/data-table-bundle`, `phil/doctrine-behaviours-bundle`,
  `phil/enums`, `phil/identity-provider-bundle`, `phil/paged-media` et `tilttek/exchange`.
- `MarkerInterfaceToAttributeRector`, configurée avec `MarkerInterface`, aussi pour les interfaces d'une application.
