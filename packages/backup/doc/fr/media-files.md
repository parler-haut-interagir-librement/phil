<!-- phil-dev source-sha256=079dba1bf2f00eb2d94ee12d2b374d3a5b4cd4f16a18401eb907f9c6bdeec89c -->
# Fichiers médias

## Répertoires nommés

`MediaArchive` reçoit les répertoires de médias de l'application, chacun sous un nom :

```php
new MediaArchive([
    'uploads' => '/srv/shop/public/uploads',
    'invoices' => '/srv/shop/var/invoices',
]);
```

Un nom est formé de lettres, de chiffres, de `-` et de `_` ; tout autre nom est refusé avec `InvalidBackupValue`.
L'archive contient les fichiers de chaque répertoire sous son nom — `uploads/2026/11/poster.jpg` — et jamais sous son
chemin : une sauvegarde faite sur une machine se restaure ainsi sur une autre dont les répertoires sont ailleurs, pourvu
que les noms soient les mêmes.

## Ce qui est archivé

`write($file)` écrit une archive POSIX ustar, lisible par son seul propriétaire dès son premier octet, et retourne son
`MediaInventory` (voir [Le manifeste](#le-manifeste)). L'archive est écrite sous forme de fichier temporaire à côté de `$file`, `.phil-tar-` suivi de
caractères aléatoires, créé en `0600`, et prend son chemin en une seule étape une fois complète ; un échec supprime le
fichier temporaire et laisse `$file` tel qu'il était. `TarWriter` fait de même seul : `close()` donne son chemin à
l'archive, `discard()` y renonce, et un écrivain ni fermé ni abandonné supprime son fichier temporaire quand il est
détruit. L'archive contient :

- chaque répertoire et chaque fichier ordinaire sous chaque répertoire, chaque répertoire suivi de ses entrées triées
  par nom, dans l'ordre des octets, pour que les mêmes fichiers donnent la même archive, avec leurs bits de permission
  et leurs heures de modification, y compris ceux du répertoire nommé lui-même ;
- **aucun lien symbolique**, qui pourrait pointer n'importe où sur la machine, ni aucun socket, tube ou périphérique ;
- un répertoire qui n'existe pas encore, sous forme de répertoire vide : une nouvelle installation sans téléversements
  se sauvegarde ;
- son manifeste, `.phil-manifest`, en dernier.

Un chemin de plus de 100 octets est coupé à une barre oblique entre le préfixe de 155 octets de l'archive et son nom ;
un chemin qui ne peut pas être coupé, ou un fichier de 8 Gio ou plus, est refusé, tout comme un fichier dont la taille
change pendant l'archivage. Un répertoire qui ne peut pas être lu en entier est nommé dans l'erreur.

**Un fichier supprimé pendant l'écriture de l'archive** — listé avec son répertoire, disparu avant d'avoir pu être lu,
comme lorsqu'une éditrice retire une ancienne affiche pendant la sauvegarde — est laissé de côté et noté : le manifeste
garde son chemin comme `vanished`, et l'inventaire le nomme, de sorte que 80 fichiers listés et un supprimé donnent
`files` 79, `vanished` `['uploads/poster.jpg']` et `inventoried()` 80. Un fichier toujours là qui ne peut pas être lu
est une autre affaire : la sauvegarde échoue avec
`The media file /srv/shop/public/uploads/poster.jpg is there but cannot be read.`

**Un répertoire supprimé pendant l'écriture de l'archive** est noté et sauté de la même façon. Chaque répertoire est
listé avant d'être archivé : celui qui disparaît entre la liste de son parent et la sienne est laissé de côté, avec ce
qu'il contenait, et le manifeste garde son chemin suivi d'une barre oblique, `vanished uploads/2025/`. Ses fichiers
n'ont jamais été listés : il ne compte pour aucun dans `inventoried()`. Un répertoire disparu avant même d'avoir pu
être distingué d'un fichier est noté comme un fichier, sans la barre. Un répertoire configuré supprimé avant d'être
listé est archivé vide, comme celui qui n'existe pas encore, et celui qui est toujours là mais ne peut pas être listé
fait échouer la sauvegarde.

L'arborescence est parcourue un répertoire à la fois, à mesure que l'archive s'écrit : seuls les noms des répertoires
en cours de parcours sont gardés en mémoire, jamais toute l'arborescence, si bien que la mémoire que prend une
archive suit la taille des répertoires sur le chemin, et non le nombre de fichiers du stockage.

## Réécriture

`extract($file)` lit d'abord toute l'archive — chaque somme de contrôle d'en-tête, chaque chemin — et la refuse, avant
d'écrire quoi que ce soit, lorsqu'un chemin nomme un répertoire qui n'a pas été donné à l'archive, ou contient un
segment vide, `.` ou `..`, une barre oblique inverse, ou un segment qui commence par une lettre de lecteur (`C:`) :
aucun d'eux ne nomme le même endroit sur tous les systèmes. Chaque fichier est ensuite écrit dans son répertoire :

- par-dessus le fichier de même chemin, avec les bits de permission et l'heure de modification qu'il avait à
  l'archivage, sauf qu'un fichier n'est jamais laissé inscriptible par les autres utilisateurs, ni setuid, setgid ou
  sticky : ces bits sont effacés, quoi que contienne l'archive ;
- par un fichier temporaire de son répertoire, `.phil-media-` suivi de caractères aléatoires, créé lisible par son
  seul propriétaire, qui reçoit son mode, vérifié ensuite, et alors seulement est renommé à son chemin en une étape :
  aucun autre utilisateur ne lit un fichier privé pendant son écriture, et un système de fichiers qui ignore le mode
  fait échouer la restauration avec `The media file … cannot be given its mode 0600.` au lieu de le laisser ouvert ;
- un lien symbolique qui se trouve à la place d'un fichier est remplacé, jamais suivi pour écrire ;
- un répertoire que la restauration crée l'est lisible par son seul propriétaire, puis reçoit le mode qu'il avait à
  l'archivage, son propriétaire gardant tous ses droits ; un répertoire qui existe déjà est restreint à ce mode, jamais
  élargi, pour qu'un répertoire privé reste privé ;
- un répertoire qui sort de son répertoire de médias par un lien est refusé ;
- les répertoires manquants sont créés, une fois trouvé dans le répertoire de médias le plus proche répertoire existant
  au-dessus d'eux : rien n'est créé par un lien qui en sort. Ceux que l'archive ne nomme pas, comme les parents du
  répertoire de médias, sont lisibles par leur seul propriétaire.

Les fichiers que l'archive ne contient pas sont laissés : une restauration ramène ce qui a été sauvegardé et laisse ce
qui a été ajouté depuis.

`prune($file)` les supprime, après `extract()`, pour que chaque répertoire soit laissé tel qu'il a été sauvegardé. Il
lit d'abord toute l'archive — un chemin qui ne nomme aucun répertoire configuré est refusé avant toute suppression.
Ensuite, dans chaque répertoire que nomme l'archive, il supprime chaque fichier, lien symbolique et fichier spécial que
l'archive ne contient pas — le lien lui-même et jamais ce vers quoi il pointe —, puis les répertoires laissés vides, les
plus profonds d'abord. Un répertoire que contient l'archive est conservé même vide, et un répertoire configuré que
l'archive ne nomme pas est laissé en entier. Il retourne le nombre d'entrées supprimées, répertoires exclus. L'élagage
est désactivé sauf s'il est demandé : un fichier téléversé après la sauvegarde disparaît dès qu'il s'exécute, alors
faites d'abord une sauvegarde du contenu actuel.

`verify($file)` lit toute l'archive, comme la première étape de `extract()`, sans rien écrire, la compare à son
manifeste, et retourne son `MediaInventory`. Elle refuse un chemin que l'archive contient deux fois — deux fichiers, deux répertoires, un fichier et un
répertoire au même endroit, ou le même endroit sous deux noms qui mènent à un seul répertoire — : `TarWriter` n'en
écrit jamais, et une restauration garderait celui qui vient en dernier, de sorte qu'une telle archive a été écrite par
autre chose, ou falsifiée. Le message nomme le chemin : `The media archive holds uploads/2026/11/poster.jpg twice.`
Chaque chemin lu est gardé sous forme d'une empreinte de 16 octets jusqu'à la fin de l'archive, de sorte que la
mémoire qu'une vérification prend croît avec le nombre d'entrées — environ cent octets chacune, quelque 100 Mo pour un
million de fichiers —, jamais avec la longueur de leurs noms ; le SHA-256 de chaque fichier est gardé avec elle, pour
le manifeste.

Une archive contient au plus `maxEntries` fichiers et répertoires, 1 000 000 par défaut, le dernier argument du
constructeur : au-delà, `verify()`, `extract()` et `prune()` la refusent, et `write()` ne l'écrit pas, puisqu'elle ne
pourrait pas être restaurée. Le manifeste ne compte pas. Relevez-le, et la limite de mémoire de PHP avec lui, pour plus
de fichiers.

`extract()` ouvre l'archive une seule fois, pour la vérifier puis pour l'extraire : un autre fichier mis à sa place
entre-temps n'est pas lu. Une archive réécrite sur place, par un processus qui l'a ouverte, n'est pas couverte : gardez
les sauvegardes là où seule l'application écrit. Un contenu qui n'est pas copié en entier fait échouer la restauration,
et le fichier de médias en place reste.

## Le manifeste

La dernière entrée d'une archive, `.phil-manifest`, liste ce que `write()` a trouvé : une ligne d'en-tête,
`phil-media-manifest 1`, puis une ligne par fichier dans l'ordre d'écriture, `file <SHA-256> <chemin>` pour un fichier
archivé et `vanished <chemin>` pour un fichier supprimé avant d'avoir pu être lu, ou un répertoire supprimé avant
d'avoir pu être listé, son chemin finissant par une barre oblique. Un chemin échappe `%`, le saut de
ligne et le retour de chariot en `%25`, `%0A` et `%0D`, comme les manifestes BagIt, pour qu'une ligne contienne
toujours un seul chemin. Son nom ne peut pas être un nom de médias, qui ne contient aucun point.

`verify()`, et donc `extract()` et une restauration, comparent les fichiers que contient l'archive à son manifeste
avant que quoi que ce soit ne soit écrit, et refusent une archive qui ne lui correspond pas, en nommant chaque chemin
avec son motif, les dix premiers :

```text
The media archive /srv/backups/shop-20261125-031500.media.tar does not match its manifest: uploads/rules.pdf is
missing from the archive; uploads/poster.pdf is not in the manifest.
```

Les motifs sont `is missing from the archive` (absent de l'archive), `is not in the manifest` (absent du manifeste),
`differs from its manifest` (même chemin, autre contenu : le nombre et la taille totale peuvent correspondre et cacher
quand même un fichier remplacé), `is listed twice in the manifest` (listé deux fois) et
`is in the archive, though its manifest says it vanished` (archivé alors que le manifeste le dit disparu). Une entrée
après le manifeste, ou un manifeste dont les lignes ne suivent pas le format, est refusé aussi. Le manifeste reste dans
l'archive, pour que le soutien puisse expliquer un écart par rapport à ce qui était là la nuit de la sauvegarde.

`MediaInventory` donne `files`, les fichiers archivés, `vanished`, les chemins supprimés pendant l'écriture de
l'archive, et `inventoried()`, les fichiers archivés et les fichiers supprimés, répertoires à part. Une archive écrite
avant l'arrivée des manifestes se lit sans manifeste : `manifest` est faux, et rien n'est connu des fichiers qui en ont
disparu. Pour refuser une telle archive au test et à la restauration, passez `requireManifest: true` :

```php
new MediaArchive(['uploads' => '/srv/shop/public/uploads'], requireManifest: true);
```

`verify()`, `extract()` et une restauration échouent alors avant toute écriture, avec
`The media archive … holds no manifest: written by an earlier release, it cannot show that no file was replaced or
removed, and this configuration requires one.` Activez-le une fois que tous les jeux gardés ont été écrits par la
0.2.0-alpha ou une version plus récente.

## Le format tar

`TarWriter` et `TarReader` sont écrits à partir de la description du format : un en-tête de 512 octets par entrée, le
contenu complété à 512 octets, deux blocs vides à la fin. Le lecteur accepte les répertoires et les fichiers ordinaires
— un type NUL est un fichier ordinaire, comme dans les anciennes archives — et refuse les liens et toute autre sorte
d'entrée, une archive sans son bloc de fin, un en-tête dont la somme de contrôle ou la signature `ustar` est erronée, et
une archive tronquée. Le contenu que le visiteur du lecteur laisse non lu est sauté sans être lu.

Le bloc de fin est fait de deux blocs vides. Une archive qui ne contient qu'un bloc vide, suivi de rien, d'une partie
de bloc ou de quoi que ce soit d'autre qu'un second bloc vide, est endommagée, et `verify()` et `extract()` la
refusent. Les octets NUL après le bloc de fin, jusqu'à l'enregistrement de 10 240 octets auquel `tar` complète ses
archives, sont ignorés ; tout autre octet après lui, ou plus de remplissage que cela, est refusé.
