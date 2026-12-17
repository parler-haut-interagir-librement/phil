<!-- phil-dev source-sha256=e65a682a1ce21e441a7f2c27127a8b9408d08ee4256d1ab31c86155ae5cf4d75 -->
# Commandes

Les commandes exigent `symfony/console`. Aucune n'affiche une clé.

## `phil:secrets-rotation:advance [secrets...]`

Ce que fait le calendrier quotidien, sur demande : chaque étape due pour les secrets nommés, ou pour tout l'inventaire.
Elle initialise les anneaux que le magasin ne contient pas encore : lancez-la à chaque déploiement. Elle échoue quand un
secret n'a pas pu avancer ou qu'un testeur a refusé sa clé préparée.

```text
$ bin/console phil:secrets-rotation:advance
remember-me: created, staged, promoted; version 4 signs
webhooks: nothing due; version 2 signs
payments: created, waiting (key 3 waits to be placed, then staged); version 2 signs
```

## `phil:secrets-rotation:rotate <secret> [--step=create|stage|test|promote|retire]`

Sans étape, une rotation commence tout de suite, avant sa date d'échéance, et va aussi loin que `advance()` la mène :
une clé qui doit être posée par une personne, ou attendre son délai de propagation, est menée plus loin par les étapes
suivantes ou par le calendrier. Avec une étape, cette étape seulement : `stage` une fois la clé en attente posée chez un
fournisseur, `test` pour interroger les testeurs sans promouvoir.

```text
$ bin/console phil:secrets-rotation:rotate payments
payments: version 2 signs; key 3 is pending (key 3 waits to be placed, then staged)
$ bin/console phil:secrets-rotation:rotate payments --step=stage
payments: version 2 signs; key 3 is staged
```

## `phil:secrets-rotation:compromise [secrets...] [--whole-ring] [--all] [--force]`

Un secret dont la clé courante a fui : une autre clé signe sur-le-champ, sans délai de propagation, et la clé compromise
ne signe ni ne vérifie plus jamais ; ce qu'elle a signé est refusé dès lors. Avec `--whole-ring`, chaque clé de l'anneau
est tenue pour connue. Avec `--all`, chaque secret initialisé de l'inventaire, tout son anneau : le serveur lui-même a
été compromis. La commande demande d'abord, sauf avec `--force` ; sans réponse, rien n'est compromis.

## `phil:secrets-rotation:status`

L'âge de chaque secret, son échéance, sa rotation en cours, ses clés et ses clés compromises. Elle échoue quand une
rotation est en retard — sept jours après son échéance et son délai de propagation —, pour qu'une surveillance alerte.

```text
+-------------+---------+------------+------------------+----------+------+-------------+
| Secret      | Version | Age (days) | Due              | Rotation | Keys | Compromised |
+-------------+---------+------------+------------------+----------+------+-------------+
| remember-me | 3       | 30         | 2026-12-31 (due) |          | 2    | 0           |
| payments    | 2       | 12         | on demand        | pending  | 2    | 0           |
+-------------+---------+------------+------------------+----------+------+-------------+
```
