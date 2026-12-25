<!-- phil-dev source-sha256=836e845988b7d24fc1ad7cdaa5fc94afa5de969032b6b6f6d78a43533e33de45 -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/error-tracking-bundle` à la suivante, et ce qu'une application y fait. Le
[journal des modifications](CHANGELOG.fr.md) donne tous les changements.

## De 0.2 à 0.3

### Peu d'en-têtes sont gardés

Un événement ne garde que les en-têtes que donnent les [Points d'extension](doc/fr/extension-points.md#les-en-têtes). Une
application qui en lit un autre le nomme :

```yaml
phil_error_tracking:
    request_headers: ['X-Request-Id']
```

### Les accès refusés sont laissés de côté

Un accès refusé, une connexion manquante et toute exception dont le `#[WithHttpStatus]` est sous 500 ne sont plus
capturés, pas plus que les exceptions d'erreurs du client que journalise le noyau. `capture.http.client_errors: true` les
capture toutes.

### Un magasin de l'application

Un service qui remplace `ErrorStore` ajoute les deux méthodes de `phil/error-tracking` 0.2, `addEvent()` et
`saveStatus()`, et remplace l'alias `OpenTransaction` quand il n'écrit pas sur la connexion de `storage.connection`. Voir
[Points d'extension](doc/fr/extension-points.md#le-magasin).

### Ce qui était déjà gardé

Les événements et les groupes écrits par la 0.2 ne sont pas filtrés de nouveau. Ils peuvent contenir le jeton d'une
adresse, l'adresse brute d'un client derrière certains hébergeurs, ou le jeton d'un service d'accès. Une application
concernée les purge un jour après le déploiement de la 0.3 :

```sh
bin/console phil:error-tracking:purge --older-than=1
```

Les groupes des erreurs du navigateur dont les cadres contenaient une telle adresse reviennent une fois, comme nouveaux
groupes.
