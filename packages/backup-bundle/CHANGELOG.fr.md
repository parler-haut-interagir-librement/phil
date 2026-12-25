<!-- phil-dev source-sha256=a8b7471dc93441060562a739742d0ac9fa9c2fd1b9da1b2978121d62391b03b3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/backup-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Sécurité

- Exige `phil/backup` 0.4.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- `max_media_entries`, 1 000 000 par défaut, est le plus grand nombre de fichiers et de répertoires d'une archive de
  médias : celle qui le dépasse n'est ni écrite, ni vérifiée, ni restaurée. Relevez-le pour plus de fichiers que cela.
- **Rupture.** `require_set_manifest`, vrai par défaut : `phil:backup:restore` et `phil:backup:verify` refusent une
  sauvegarde chiffrée sans le manifeste de son jeu, écrite avant phil/backup 0.3. Mettez-le à faux tant que la rotation
  garde de telles sauvegardes.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `phil/backup` 0.3.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- `phil:backup:create` et `phil:backup:verify` disent combien des fichiers de médias inventoriés l'archive contient,
  « 1283 of 1284 inventoried file(s) », et nomment chaque fichier supprimé pendant l'écriture de l'archive, que la
  sauvegarde ne contient pas. Le test d'une archive écrite avant les manifestes dit qu'il ne peut pas savoir quels
  fichiers ont été supprimés.
- Ils nomment aussi chaque répertoire de médias supprimé pendant l'écriture de l'archive, entre la liste de son parent
  et la sienne, que la sauvegarde ne contient pas avec ses fichiers ; ils nomment les dix premiers chemins supprimés et
  comptent le reste, « And 2 more removed while the archive was written. », pour qu'une arborescence supprimée pendant
  la sauvegarde n'inonde pas la sortie.
- `require_media_manifest`, faux par défaut : vrai, `phil:backup:restore` et `phil:backup:verify` refusent une archive
  des médias écrite avant l'arrivée des manifestes, par phil/backup 0.1, qui ne peut pas montrer qu'aucun fichier n'a
  été remplacé ni supprimé.

### Modifié

- Exige `phil/backup` 0.2.0-alpha, dont l'archive des médias porte son manifeste et note les fichiers supprimés pendant
  son écriture ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/backup` 0.1.6-alpha, dont `BackupDirectory::publish()` ne laisse plus deux sauvegardes du même nom
  s'écraser ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-01

### Modifié

- `phil:backup:create` et `phil:backup:restore` datent le nouvel ensemble par le service `clock` quand il existe, et
  par l'horloge globale de `symfony/clock`, `Clock::get()`, autrement, comme le fait `phil:backup:monitor` :
  `CreateBackupCommand` et `RestoreBackupCommand` prennent l'horloge comme dernier argument, et
  `ClockSensitiveTrait::mockTime()` fige les trois dans un test. Exige `symfony/clock` 8.2.

### Sécurité

- Exige `phil/backup` 0.1.5-alpha, qui écrit une sauvegarde illisible par les autres utilisateurs de la machine dès son
  premier octet et ne restaure aucun fichier qu'ils peuvent réécrire ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-24

### Ajouté

- `BackupLock`, un verrou exclusif par répertoire de sauvegarde sur Symfony Lock, détenu par `phil:backup:create` (la
  sauvegarde et la rotation qui la suit), `phil:backup:restore` (la copie prise d'abord, la restauration et le retrait
  des copies plus anciennes) et `phil:backup:verify` : une commande qui le trouve pris échoue aussitôt et ne change
  rien, de sorte qu'une rotation ne retire jamais un ensemble qu'une autre commande écrit ou teste. Configuré sous
  `lock` — `enabled`, `factory` (un magasin flock dans le répertoire temporaire du système par défaut), `ttl` — ; le
  bundle exige `symfony/lock`.
- `phil:backup:monitor` : si la plus récente sauvegarde sans étiquette a été prise il y a moins de
  `monitor.max_age_hours` heures, 26 par défaut, ou de `--max-age` ; elle sort avec `1` quand ce n'est pas le cas, pour
  que la surveillance le lise.
- Le [guide des commandes](doc/fr/commands.md#combien-de-temps-garder-une-copie-étiquetée-anonymized) dit qu'une copie
  étiquetée `anonymized` contient encore des renseignements personnels, et comment lui donner une durée de
  conservation.

### Modifié

- Les tests vérifient qu'un processus arrêté est terminé avec `kill -0`, sans `ps`, que certains conteneurs
  n'installent pas.
- Exige la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6, `symfony/event-dispatcher-contracts` 3.8).

## 0.1.1-alpha - 2026-11-14

### Ajouté

- `warn_after` (3600 secondes par défaut, nul ou 0 pour jamais) : un outil client encore en cours après ce délai est
  journalisé comme un avertissement sur le canal `backup`, une seule fois, et annoncé par l'événement
  `BackupToolRunningLong` — le nom de son outil, l'identifiant de son processus et le seuil, des identifiants seulement
  — pour que la surveillance puisse distinguer une sauvegarde lente d'une sauvegarde bloquée.
- `grace_period` (10 secondes par défaut) : le temps donné à un outil client au-delà de son `timeout` pour s'arrêter
  après SIGTERM avant de recevoir SIGKILL.
- `ProcessCommandRunner` prend le seuil d'avertissement, le délai de grâce, un journal PSR-3 facultatif et un
  répartiteur d'événements facultatif après ses arguments existants.

### Modifié

- Un outil client au-delà de son `timeout` reçoit SIGTERM, puis SIGKILL après le délai de grâce, et la sauvegarde
  échoue avec un `BackupFailed` qui nomme l'outil et la limite, au lieu de la `ProcessTimedOutException` de Symfony
  Process après un SIGKILL immédiat. `timeout: 0` signifie toujours aucune limite ; un `timeout`, un `warn_after` ou un
  `grace_period` négatif fait échouer la construction du conteneur.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `DatabaseClients` : le client `phil/backup` d'une connexion Doctrine DBAL — SQLite, MySQL, MariaDB ou PostgreSQL —
  selon ses paramètres, sans se connecter ; une base SQLite en mémoire ou une autre plateforme refusées.
- `ProcessCommandRunner` : les outils clients trouvés dans le `PATH` ou là où le dit la configuration, exécutés avec
  Symfony Process sans interpréteur de commandes, avec une limite de temps facultative, leur sortie rendue.
- `PhilBackupBundle` : les clés `connection`, `directory`, `binaries`, `timeout`, `key`, `allow_unencrypted`, `media`,
  `rotation`, `restore` et `verify` ; une configuration sans clé refusée sauf si `allow_unencrypted` est vrai ;
  `Backups` sur le client, le répertoire, le chiffrement quand une clé est donnée, l'archive
  des médias et la rotation quand elle est réglée, et le `RestoreGuard` ; avec une clé, les sauvegardes en clair
  refusées à la restauration et à la vérification sauf si `allow_unencrypted` est vrai ; un mauvais nom de média fait
  échouer la construction.
- `phil:backup:create` (`--label`, `--no-media`, `--no-rotate`) : un nouvel ensemble, puis les ensembles échus retirés.
- `phil:backup:restore` (`--confirm`, `--database`, `--no-media`, `--prune`) : refusée en production sauf si
  `PHIL_BACKUP_ALLOW_PRODUCTION_RESTORE` nomme la base de données, sans `--confirm`, ou sans le nom de la base retapé,
  demandé sur une console interactive ; le contenu actuel sauvegardé d'abord comme `before-restore`, les
  `restore.keep_before_restore` plus récentes de ces copies gardées une fois la restauration réussie ; les fichiers
  médias que l'ensemble ne contient pas retirés avec `--prune`.
- `phil:backup:verify` : le test de restauration, dans un fichier SQLite temporaire ou dans la base de travail de
  `verify.database`, avec l'archive des médias lue en entier.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
