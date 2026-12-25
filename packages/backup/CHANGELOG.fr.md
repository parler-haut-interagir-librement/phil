<!-- phil-dev source-sha256=e78b00ca8830e9e4d0bcc7b9700c60b042bd10f35f1e92246955a734c399aa1c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/backup` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Corrigé

- Une sauvegarde est sur le disque avant de recevoir son nom : `BackupDirectory::publish()` synchronise le fichier
  temporaire, puis le répertoire sur les systèmes qui le permettent. Après une panne de courant, une sauvegarde nommée
  pouvait être vide, et la rotation supprimait ensuite la bonne. Un contenu que le disque ne prend pas fait échouer la
  sauvegarde.
- `TarWriter::close()` échoue quand les derniers octets de l'archive ne peuvent pas être écrits, sur un disque plein
  par exemple, et laisse l'archive déjà en place. L'échec était ignoré et le fichier tronqué prenait le chemin.

### Sécurité

- Un fichier de médias restauré est entier, ou celui qui était en place reste. Une copie que le disque ne prenait pas en
  entier, ou tirée d'une archive tronquée entre-temps, prenait le chemin du fichier avant que l'échec se voie à l'en-tête
  suivant.
- `MediaArchive::extract()` extrait l'archive qu'elle a vérifiée, ouverte une seule fois : elle ouvrait le fichier une
  deuxième fois, si bien qu'une archive mise à sa place entre-temps était écrite sans être vérifiée. `TarReader` ouvre son
  archive à sa construction, et refuse là celle qui ne peut pas être lue. Un fichier réécrit sur place n'est pas couvert :
  gardez les sauvegardes là où seule l'application écrit.
- Une entrée annoncée plus longue que ce qui reste de l'archive est refusée avant que rien n'en soit copié.
- Une archive de médias contient `maxEntries` fichiers et répertoires, 1 000 000 par défaut, le dernier argument de
  `MediaArchive` : la vérifier coûte de la mémoire pour chacun, et une archive d'entrées minuscules pouvait l'épuiser.
  Celle qui le dépasse n'est ni lue ni écrite : relevez-le pour plus de fichiers que cela.
- **Rupture.** `Backups` prend `requireSetManifest`, vrai par défaut : `restore()` et `verify()` refusent un fichier
  chiffré sans le manifeste de son jeu, écrit avant la 0.3. Deux tels fichiers, renommés à partir de deux jeux,
  étaient restaurés ensemble, ce que rien ne pouvait reconnaître. Passez `requireSetManifest: false` tant que la
  rotation garde de tels jeux.

## 0.3.0-alpha - 2026-12-16

### Sécurité

- Les fichiers d'un jeu chiffré sont liés entre eux : chacun est chiffré avec un `BackupManifest`, authentifié avec
  chaque bloc, qui donne l'identifiant aléatoire du jeu, le rôle du fichier et si le jeu contient une archive des
  médias. `restore()` et `verify()` refusent, avant d'écrire quoi que ce soit, une archive des médias à la place du
  fichier de base de données ou l'inverse, un fichier de base de données et une archive des médias de deux jeux, et un
  jeu dont l'archive des médias a disparu, à moins que sa base de données soit restaurée seule avec `media: false`.
  Quiconque peut écrire dans le stockage des sauvegardes pouvait renommer des fichiers pour qu'une restauration apparie
  un vidage à l'archive d'un autre jeu, ou saute ses médias sans un mot. Les fichiers chiffrés avant, sans manifeste, ne
  se lisent qu'entre eux.
- Un fichier de médias restauré est écrit dans un fichier temporaire de son répertoire, lisible par son seul
  propriétaire, qui reçoit son mode, vérifié, puis est renommé à son chemin en une étape. Il était écrit sur place avec
  le mode par défaut du processus avant de recevoir le sien, si bien que les autres utilisateurs de la machine
  pouvaient lire un fichier privé pendant sa restauration ; un système de fichiers qui ignore le mode fait maintenant
  échouer la restauration au lieu de laisser le fichier ouvert.
- La restauration garde les restrictions des répertoires de médias : le répertoire nommé est archivé avec son propre
  mode au lieu de `0755`, un répertoire que la restauration crée l'est lisible par son seul propriétaire puis reçoit
  son mode archivé, et un répertoire qui existe est restreint à ce mode, jamais élargi. Les répertoires étaient créés
  en `0755` quels qu'ils soient, si bien qu'un répertoire privé devenait lisible par tous les utilisateurs de la
  machine.

### Ajouté

- `BackupManifest` et `BackupComponent` : `BackupCipher::encrypt()` prend un manifeste en troisième argument et l'écrit
  dans la version 3 du format ; `decrypt()` le rend, null pour un fichier de version 1 ou 2.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Une archive des médias se termine par son manifeste, `.phil-manifest` : le SHA-256 de chaque fichier par chemin, et
  le chemin de chaque fichier supprimé après que son répertoire a été listé (VA35). `MediaArchive::verify()`, et donc
  `extract()`, une restauration et un test de restauration, comparent les fichiers que contient l'archive à ce
  manifeste avant que quoi que ce soit ne soit écrit, et refusent une archive qui ne lui correspond pas, en nommant
  chaque chemin avec son motif : absent de l'archive, absent du manifeste, différent, listé deux fois, ou archivé alors
  qu'il a disparu. Un fichier remplacé par un autre de même taille ne passe plus. Une archive écrite par une version
  antérieure, sans manifeste, se lit toujours.
- Un fichier de médias supprimé pendant l'écriture de l'archive est laissé de côté et noté avec son chemin au lieu de
  faire échouer la sauvegarde (VA34) : `write()` et `verify()` donnent un `MediaInventory` (`files`, `vanished`,
  `inventoried()`), que `BackupSet::$mediaInventory` donne pour le jeu que retourne `create()` et
  `Verification::$mediaInventory` au test de restauration. Un fichier toujours là qui ne peut pas être lu fait échouer
  la sauvegarde avec son propre message, `The media file … is there but cannot be read.`
- Un répertoire de médias supprimé pendant l'écriture de l'archive, entre la liste de son parent et la sienne, est
  laissé de côté et noté de la même façon, son chemin finissant par une barre oblique, `vanished uploads/2025/`, au
  lieu de faire échouer la sauvegarde ; il ne compte pour aucun fichier dans `inventoried()`. Chaque répertoire est
  listé avant d'être archivé : l'archive ne contient jamais un répertoire disparu. Un répertoire configuré supprimé
  avant d'être listé est archivé vide.
- `MediaArchive` prend `requireManifest` en deuxième argument, faux par défaut : vrai, `verify()`, `extract()`, une
  restauration et un test de restauration refusent une archive écrite avant l'arrivée des manifestes, qui ne peut pas
  montrer qu'aucun fichier n'a été remplacé ni supprimé.
- `TarWriter::addFile()` et la nouvelle `addStream()` donnent le SHA-256 du contenu écrit, relu dans l'archive ;
  `TarReader::read()` donne aussi à son visiteur une fonction d'empreinte, et sa fonction de copie copie aussi dans un
  flux.

### Modifié

- `MediaArchive::write()` et `verify()` donnent un `MediaInventory` au lieu du nombre de fichiers, qui est son `files`.
  `TarWriter::addFile()` donne null pour une source qui n'existe plus, au lieu d'échouer.
- Une sauvegarde chiffrée nomme son algorithme : la version 2 du format ajoute, après la version, un octet de
  `BackupAlgorithm`, `1` pour le flux secret de libsodium, authentifié avec chaque bloc (DM-1, agilité
  cryptographique). Un algorithme ultérieur, hybride post-quantique par exemple, devient un nouveau cas plutôt qu'une
  nouvelle supposition. Un fichier d'un algorithme inconnu est refusé avec `… is encrypted with an algorithm this
  version does not read.` Les fichiers de la version 1 se déchiffrent toujours ; ceux de la version 2 ne se
  déchiffrent pas avec une version antérieure.
- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets qui
  exigent la 0.2 s'installent à côté de la branche principale.

## 0.1.6-alpha - 2026-12-08

### Sécurité

- Sur un système de fichiers sans liens physiques, `BackupDirectory::publish()` ne laisse plus deux sauvegardes d'un
  même nom s'écraser l'une l'autre : il vérifiait que le nom était libre, puis renommait le fichier temporaire, et une
  sauvegarde publiée entre les deux était remplacée. Le nom est maintenant réclamé d'abord par un fichier vide créé
  seulement quand aucun fichier ne le porte, que le fichier temporaire remplace ensuite ; la seconde sauvegarde échoue,
  et un échec ne laisse aucune réclamation derrière lui.

## 0.1.5-alpha - 2026-11-29

### Sécurité

- `MediaArchive::extract()` retire le bit d'écriture pour les autres utilisateurs, et les bits setuid, setgid et
  sticky, de chaque fichier qu'il restaure, quel que soit le mode que contient l'archive : une archive forgée ou
  négligée ne laisse plus un fichier que n'importe qui sur la machine peut réécrire.

## 0.1.4-alpha - 2026-11-24

### Ajouté

- Le [guide de rotation](doc/fr/rotation.md#les-jeux-étiquetés-et-leur-conservation) donne aux jeux étiquetés une
  période de conservation, par nombre ou par âge, et dit qu'une copie étiquetée `anonymized` reste un renseignement
  personnel ; il dit aussi que `Backups` ne prend aucun verrou, et quand une application en a besoin d'un.

### Modifié

- `MediaArchive::verify()`, et donc `extract()` et `Backups::verify()`, refusent une archive qui contient deux fois un
  chemin — deux fichiers, deux répertoires, un fichier et un répertoire au même endroit, ou un endroit sous deux noms
  de médias —, ce que `TarWriter` n'écrit jamais et qu'une restauration réglerait en gardant celui qui est venu en
  dernier.

## 0.1.3-alpha - 2026-11-20

La restauration d'une archive tar ne crée jamais un répertoire hors de son répertoire de médias.

### Modifié

- `MediaArchive::verify()`, `extract()` et `prune()` refusent un chemin d'archive qui contient une barre oblique
  inverse, ou un segment qui commence par une lettre de lecteur, comme un chemin qui contient un segment `..` : ni
  l'un ni l'autre ne nomme le même endroit sur tous les systèmes.
- `MediaArchive::extract()` vérifie que le plus proche répertoire existant au-dessus d'un répertoire manquant se trouve
  dans son répertoire de médias, à travers ses liens, avant de créer quoi que ce soit : un lien hors du répertoire de
  médias ne reçoit plus les répertoires vides de l'archive avant que le chemin soit refusé.

## 0.1.2-alpha - 2026-11-18

Chaque fichier d'une sauvegarde n'est lisible que par son propriétaire dès le moment où il existe, et
un répertoire de sauvegarde ouvert est restreint à son propriétaire. Voir [Le répertoire](doc/fr/backup-sets.md#le-répertoire).

### Ajouté

- L'argument `tightenOpenDirectory` de `BackupDirectory`, vrai par défaut : faux refuse un répertoire ouvert à son
  groupe ou aux autres utilisateurs au lieu de le restreindre.
- L'argument `tightenOpenDirectory` de `BackupCipher`, vrai par défaut : faux refuse un répertoire cible ouvert à son
  groupe ou aux autres utilisateurs au lieu de le restreindre.
- `BackupDirectory::publish()` : un fichier temporaire du répertoire prend son nom définitif en une étape, par un lien
  physique, jamais par-dessus un fichier existant, ou par un renommage sur un système de fichiers sans liens physiques.
- `TarWriter::discard()` : l'archive abandonnée, son fichier temporaire retiré ; un écrivain ni fermé ni abandonné le
  retire quand il est détruit.

### Modifié

- `BackupDirectory` restreint à `0700` un répertoire existant ouvert à son groupe ou aux autres utilisateurs avant que
  quoi que ce soit y soit écrit, et le refuse, avec un `BackupFailed` qui nomme le répertoire et son mode, quand il ne
  peut être restreint. La lecture des jeux ne change jamais le mode.
- `Backups::create()` écrit chaque fichier d'un jeu, chiffré ou en clair, comme un fichier temporaire du répertoire
  créé en `0600`, puis lui donne son nom ; un jeu qui échoue ne retire que ses propres fichiers, jamais un fichier
  auquel une autre sauvegarde a donné le même nom.
- `TarWriter::create()` et `MediaArchive::write()` écrivent l'archive comme un fichier temporaire à côté de son chemin,
  créé en `0600`, qui prend le chemin quand l'archive est fermée ; un échec laisse le chemin tel qu'il était.
- `BackupCipher::encrypt()` et `decrypt()` écrivent la cible comme un fichier temporaire de son répertoire, créé en
  `0600`, puis le renomment vers la cible, remplaçant un fichier de ce nom ; un échec laisse la cible telle qu'elle
  était et retire le fichier temporaire. Un répertoire manquant est créé en `0700` ; un répertoire existant ouvert à son
  groupe ou aux autres utilisateurs est restreint à `0700`, ou refusé avec un `BackupFailed` qui le nomme avec son mode
  quand il ne peut l'être.
- `BackupDirectory::temporary()` crée son fichier dans le répertoire vers lequel pointe un lien symbolique, et retire
  le fichier que `tempnam()` crée dans le répertoire temporaire du système quand il ne peut écrire dans le répertoire
  de sauvegarde.

### Sécurité

- Une sauvegarde en clair, ou une archive de médias, était écrite à son chemin définitif avec le mode par défaut, puis
  restreinte à `0600` : un autre utilisateur de la machine pouvait la lire pendant son écriture, depuis un répertoire
  qui lui était ouvert. Aucun octet d'une sauvegarde n'est lisible par un autre utilisateur à aucun moment.
- `BackupCipher` ouvrait sa cible avec le mode par défaut, puis la restreignait à `0600`, et un déchiffrement qui
  échouait laissait le début authentifié du fichier à la cible : une copie en clair ou chiffrée écrite hors d'un
  répertoire de sauvegarde pouvait être lue par un autre utilisateur pendant son écriture. La cible n'est maintenant
  lisible que par son propriétaire dès le moment où elle existe, et reçoit la copie entière ou pas du tout.

## 0.1.1-alpha - 2026-11-14

### Corrigé

- `TarReader` : la fin d'une archive est deux blocs vides ; une archive coupée après son premier bloc vide, ou dont le
  bloc vide est suivi d'autre chose qu'un second, est refusée comme endommagée par `MediaArchive::verify()` et
  `extract()` au lieu d'être lue comme complète. Le remplissage NUL après le bloc de fin, jusqu'à l'enregistrement de
  10 240 octets, est ignoré ; tout autre octet après lui est refusé.

### Modifié

- `MediaArchive::write()` parcourt les répertoires de médias un répertoire à la fois pendant qu'il écrit l'archive, au
  lieu de garder en mémoire chaque chemin de l'arborescence : chaque répertoire est suivi de ses entrées triées par nom,
  dans l'ordre des octets. Une archive des mêmes fichiers reste la même d'une sauvegarde à l'autre ; à côté de l'ordre
  par chemin entier de 0.1.0-alpha, seuls les noms voisins qui en prolongent un autre par un octet inférieur à `/`,
  comme `a` et `a-b`, sont ordonnés autrement.
- `TarReader` calcule la somme de contrôle de chaque en-tête en additionnant les valeurs de ses octets au lieu de
  construire un tableau d'un élément par octet : lire une archive de 100 000 petites entrées prend environ le tiers du
  temps.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `DatabaseIdentity` : la plateforme, l'hôte et le nom d'une base de données, `describe()`, `isFile()` et
  `typedName()`, le nom qu'une personne tape de nouveau pour confirmer une restauration.
- `DatabaseClient` et `CommandRunner` (ports) : sauvegarde, restauration, `withDatabase()` pour une restauration dans
  une autre base, et `check()` après une restauration ; des outils trouvés et exécutés par l'application, leur sortie
  rendue.
- `SqliteClient`, `MysqlClient` et `PostgresqlClient` sur les outils clients : MySQL et MariaDB lisent leurs
  identifiants dans un fichier d'options réservé au propriétaire, le seul qu'ils lisent, retiré une fois l'outil
  exécuté, et restaurent avec leurs commandes shell désactivées (`--sandbox`, `--system-command=OFF`), un client qui ne
  peut faire ni l'un ni l'autre étant refusé ; PostgreSQL lit ses identifiants dans l'environnement de l'outil ;
  un nom de fichier SQLite qui terminerait une commande point est refusé, une sauvegarde SQLite manquante n'est jamais
  restaurée, et une copie SQLite restaurée passe `PRAGMA integrity_check`.
- `BackupKey` et `BackupCipher` : des clés de 32 octets en base64, des fichiers chiffrés par le flux secret de
  libsodium en morceaux de 64 Kio sous un en-tête versionné, chaque morceau authentifié et le dernier marqué final,
  pour qu'une autre clé, un fichier modifié, réordonné, coupé ou prolongé soit refusé.
- `TarWriter`, `TarReader` et `TarEntry` : des archives POSIX ustar de répertoires et de fichiers ordinaires, les
  chemins longs séparés en préfixe et nom, les sommes de contrôle vérifiées, les liens et autres entrées refusés.
- `MediaArchive` : des répertoires de médias nommés archivés triés, les liens et fichiers spéciaux laissés de côté, un
  répertoire manquant archivé vide ; une archive vérifiée en entier avant que quoi que ce soit soit écrit, réécrite
  par-dessus les fichiers du même chemin, jamais à travers un lien et jamais hors de son répertoire ; `prune()`
  retirant ce que les répertoires contiennent et que l'archive ne contient pas, les liens non suivis.
- `BackupDirectory` et `BackupSet` : des jeux nommés d'après la base de données, l'heure en UTC et une étiquette
  facultative, le fichier de la base et l'archive de médias du même chiffrement à côté ; les jeux et le dernier jeu
  sans étiquette d'un chiffrement, un jeu de n'importe quel fichier donné par son
  chemin, les fichiers temporaires réservés au propriétaire dans le répertoire ; une racine déjà prise reçoit un
  numéro de copie, `_2` et plus, pour que deux jeux de la même étiquette dans la même seconde ne s'écrasent jamais.
- `RotationPolicy` : les dernières sauvegardes et la plus récente de chacun des derniers jours, semaines ISO et mois,
  en UTC ; les jeux étiquetés jamais soumis à la rotation.
- `RestoreGuard` : une restauration refusée en production à moins que `PHIL_BACKUP_ALLOW_PRODUCTION_RESTORE` contienne
  le nom de la base, puis sans sa confirmation, puis sans le nom tapé de nouveau.
- `Backups` : `create()` chiffrant chaque fichier au passage et retirant un jeu laissé à moitié écrit, `prune()`,
  `keepLatest()` bornant les jeux d'une étiquette, `find()`, `restore()` lisant l'archive de médias en entier avant
  que la base soit touchée, élaguant les médias sur demande, avec sa `Restoration`, et `verify()` avec sa
  `Verification`, le test de restauration dans une copie de la base ; avec une clé, un jeu en clair refusé par
  `find()`, `restore()` et `verify()` à moins que `$allowUnencrypted` l'accepte.
- `BackupError`, `BackupFailed`, `InvalidBackupValue` et `RestoreRefused`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
