<!-- phil-dev source-sha256=8b65d3e2bc9a6b8e7b5401595257bed2702449d6125fe02865ab08e034ab241c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\Rector\PhilSetList` | Les jeux de règles à passer à `withSets()` : `COMPOSER_BASED` pour tous les paquets, et une constante pour chaque [paquet](rules.md) |
| `Phil\Rector\MarkerInterfaceToAttributeRector` | La règle qui donne à une classe l'attribut qui a remplacé son interface marqueur |
| `Phil\Rector\MarkerInterface` | Une interface, son attribut, et les attributs qui laissent une classe telle quelle |
