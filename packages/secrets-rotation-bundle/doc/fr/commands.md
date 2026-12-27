<!-- phil-dev source-sha256=dbee68c99f4864a9f6e45502b1e95c265585f95b02d6c77b2483fbe81ba6156c -->
# Commandes

Les commandes exigent `symfony/console`. Aucune n'affiche une clé.

## `phil:secrets-rotation:advance [secrets...] [--init]`

Ce que fait le calendrier quotidien, sur demande : chaque étape due pour les secrets nommés, ou pour tout l'inventaire.
Elle initialise l'anneau d'un secret que vous avez ajouté : lancez-la à chaque déploiement. Elle échoue quand un secret
n'a pas pu avancer ou qu'un testeur a refusé sa clé préparée ; les autres avancent quand même.

Quand le magasin ne contient aucun anneau, elle échoue et ne crée rien, puisque des clés perdues avec leur dossier ont
la même apparence. À une première installation, `--init` dit que le magasin est neuf : donnez-la une seule fois, à la
main, jamais dans un script de déploiement.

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

Chaque secret est compromis pour soi : un échec n'arrête aucun des autres. La commande échoue alors, nomme les secrets
dont les clés qui ont fui **servent encore**, et donne la commande à relancer pour ceux-là seulement. Elle rappelle
aussi ce qui reste à faire pour un secret `after_rewrap` — chiffrer de nouveau ce que les clés compromises ont chiffré —
ou `forever` — continuer de chercher sous elles.

```text
$ bin/console phil:secrets-rotation:compromise --all --force
remember-me: version 4 signs; 3 keys compromised
payments: NOT compromised, its keys still serve: The key ring of secret "payments" does not read: the key ring document is not JSON: Syntax error.
webhooks: version 3 signs; 2 keys compromised
```

## `phil:secrets-rotation:status`

L'âge de chaque secret, son échéance, sa rotation en cours, ses clés et ses clés compromises. Elle échoue quand une
rotation est en retard — sept jours après son échéance et son délai de propagation — ou qu'un anneau ne se lit pas, pour
qu'une surveillance alerte ; les autres secrets sont quand même montrés. Elle avertit d'un secret qui tourne plus vite
que ses clés précédentes ne se retirent : son anneau se remplit, et ses rotations s'arrêtent à 24 clés.

Un secret gardé pour toujours (`forever`) avec un `max_age` atteint cette limite, même s'il tourne lentement, après
23 rotations : la commande dit combien il en reste, puis qu'elles se sont arrêtées. Seule une compromission remplace
alors sa clé. Une liste de recherche qui doit tourner plus longtemps demande un `max_age` plus long, ou aucun, pour ne
tourner que sur compromission.

```text
+-------------+---------+------------+------------------+----------+------+-------------+
| Secret      | Version | Age (days) | Due              | Rotation | Keys | Compromised |
+-------------+---------+------------+------------------+----------+------+-------------+
| remember-me | 3       | 30         | 2026-12-31 (due) |          | 2    | 0           |
| payments    | 2       | 12         | on demand        | pending  | 2    | 0           |
+-------------+---------+------------+------------------+----------+------+-------------+
```

Avec `--format=json`, un objet par secret — `secret`, `initialized`, `version`, `age_days`, `due_at`, `due`,
`overdue`, `rotation`, `keys`, `compromised_keys`, `rotations_left`, nul sauf pour un secret gardé `forever` avec un
`max_age` — et `overdue` pour l'ensemble ; jamais une clé. Un
secret dont l'anneau ne se lit pas n'a que `secret` et `error`.

## Symfony AI Mate

Le bundle est une extension de [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), la ligne de
commande qui donne à un agent de code les outils d'un projet, en développement : l'`extra.ai-mate` de son
`composer.json` dirige Mate vers `src/Integration/Mate/` et `config/mate.php`. Une fois `symfony/ai-mate` installé
(`composer require --dev symfony/ai-mate`, 1.0 bêta ou plus récente) et l'extension activée (`vendor/bin/mate
discover`), l'outil `phil-secrets-rotation-status` exécute `bin/console phil:secrets-rotation:status --format=json` dans
le projet et rend son rapport : versions, âges, dates et nombres de clés, jamais une clé.

```shell
vendor/bin/mate tools:call phil-secrets-rotation-status
```
