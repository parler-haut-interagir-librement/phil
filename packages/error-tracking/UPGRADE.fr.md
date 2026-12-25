<!-- phil-dev source-sha256=f0ed34fc519130038dc901926a5069e65d40c8b3fc4a9faba8ea52701cfe625b -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/error-tracking` à la suivante, et ce qu'une application y fait. Le
[journal des modifications](CHANGELOG.fr.md) donne tous les changements.

## De 0.1 à 0.2

### Peu d'en-têtes sont gardés

`RequestSummary` ne garde que les en-têtes de `RequestSummary::DEFAULT_HEADERS`. Une application qui en lit un autre
dans ses événements, comme `X-Request-Id`, le nomme dans le dernier argument du constructeur ou de
`RequestSummary::anonymized()`. Voir [Assainissement](doc/fr/scrubbing.md#les-en-têtes).

### Un magasin a deux méthodes de plus

Une classe qui implémente `ErrorStore` ajoute `addEvent()` et `saveStatus()`, décrites dans
[Points d'extension](doc/fr/extension-points.md#errorstore). Le code qui résout, ignore ou rouvre un groupe appelle
`saveStatus()` là où il appelait `save()`.

### Ce qui était déjà gardé

Les événements et les groupes écrits par la 0.1 ne sont pas filtrés de nouveau : ils peuvent contenir les jetons et les
adresses que nomme le journal des modifications. Une application concernée les purge.
