<!-- phil-dev source-sha256=52bdbb64d86ee22e5ad33fae8aac1c5ef55d8c0c79acd7d642b948950a48c989 -->
# Limites et sécurité

Un paquet est écrit par quelqu'un d'autre, sur une autre plateforme, et peut être fabriqué pour nuire au serveur qui le
lit. La bibliothèque le lit comme une entrée hostile : chaque lecture est bornée, chaque chemin vérifié, et rien de ce
que contient le paquet n'est extrait, récupéré ni exécuté.

## Les limites

`PackageLimits` contient les bornes d'une lecture. Chaque borne est un nombre positif ; `InvalidLimits` est levée dans le
cas contraire.

| Argument | Valeur par défaut | Borne |
|---|---|---|
| `archiveBytes` | 512 Mio | La taille du fichier d'archive |
| `entries` | 10 000 | Les entrées de l'archive, répertoires compris |
| `entryBytes` | 256 Mio | La taille d'un fichier une fois décompressé |
| `totalBytes` | 2 Gio | La taille de tous les fichiers une fois décompressés : annoncée par les entrées, et lue |
| `ratio` | 200 | Combien de fois un fichier de plus de 1 Mio peut être compressé |
| `manifestBytes` | 4 Mio | La taille de `imsmanifest.xml`, de `cmi5.xml` ou de `tincan.xml` |
| `depth` | 16 | La profondeur d'imbrication des éléments d'une organisation SCORM ou des blocs d'une structure cmi5 |
| `items` | 5 000 | Les éléments, les ressources, les blocs et les unités, ou les activités xAPI qu'un manifeste décrit |
| `manifestNodes` | 500 000 | Les nœuds XML d'un manifeste — ses éléments, attributs, textes et commentaires —, comptés avant qu'il soit chargé |
| `manifestDepth` | 64 | La profondeur d'imbrication des éléments XML d'un manifeste, sa racine à 1, vérifiée avant qu'il soit chargé |
| `references` | 50 000 | Les fichiers et les dépendances que les ressources d'un manifeste SCORM nomment en tout |
| `referenceBytes` | 16 Mio | Les octets des références d'un manifeste SCORM, chacune comptée avec les `xml:base` contre lesquels elle est résolue |

```php
use Phil\ElearningPackages\PackageLimits;

$limits = new PackageLimits(archiveBytes: 50 * 1024 * 1024, entries: 2_000, depth: 8);
```

Les constantes de `PackageLimits` contiennent les valeurs par défaut, pour une configuration qui les montre.

## L'archive

`ZipPackage::open()` vérifie toute l'archive avant qu'un fichier soit lu, et la refuse avec `PackageRefused` :

| Vérification | Refusé |
|---|---|
| Le fichier | Absent, illisible, plus gros que `archiveBytes`, ou n'est pas une archive ZIP |
| Nombre d'entrées | Au-delà de `entries` |
| Nom de chaque entrée | Pas un chemin qu'accepte `PackagePath` ; voir plus bas |
| Noms qui ne diffèrent que par la casse | Le second : sur un disque qui ignore la casse, il écraserait le premier |
| Liens symboliques | Toute entrée dont le mode Unix est un lien |
| Entrées chiffrées | Toutes |
| Taille annoncée par une entrée, et leur somme | Au-delà de `entryBytes`, ou de `totalBytes` |
| Taux de compression d'une entrée de plus de 1 Mio | Au-delà de `ratio` : une bombe de compression |

Une entrée de répertoire est vérifiée pour son nom et laissée de côté pour le reste : `files()` ne liste que des
fichiers.

`read()` lit ensuite un fichier par un flux qui s'arrête un octet après ce que son entrée annonçait, de sorte qu'une
archive dont les en-têtes mentent est refusée plutôt que crue. Son second argument, `$maxBytes`, refuse un fichier plus
gros avant que le moindre octet soit décompressé : `PackageReader` lui donne `manifestBytes`. Un fichier dont la taille n'est pas celle annoncée, dont
les données s'arrêtent trop tôt ou dont le CRC-32 ne correspond pas est refusé, et les octets lus dans l'archive
comptent de nouveau contre `totalBytes`. Un avertissement que l'extension zip lève sur une entrée corrompue est
transformé en refus, jamais laissé au gestionnaire d'erreurs de l'application. Après `close()`, toute lecture est
refusée.

## Les chemins

`PackagePath::check()` n'accepte un chemin dans un paquet que s'il est :

- de 1 à 1 024 octets d'UTF-8 ;
- relatif et séparé par `/` : aucun `/` initial, aucune barre oblique inverse, aucun deux-points — donc pas de `C:` —,
  aucun caractère de contrôle ;
- fait d'au plus 32 segments, aucun vide, `.` ou `..`.

Un chemin qui sortirait du paquet est refusé, jamais nettoyé. Dans un refus, le chemin est montré avec ses caractères de
contrôle remplacés et coupé à 120 caractères.

`PackagePath::resolve()` lit la référence d'un manifeste comme une URI relative selon ses valeurs `xml:base` : sa requête
et son fragment mis à part, ses échappements décodés — de sorte que `%2e%2e/` devient `../` —, ses segments `.` retirés,
puis vérifiée.

## Les manifestes

`imsmanifest.xml`, `cmi5.xml` et `tincan.xml` sont analysés par l'extension DOM de PHP :

- un document plus long que `manifestBytes` est refusé d'après la taille que son entrée annonce, avant d'être décompressé,
  puis de nouveau avant d'être analysé ;
- un passage en flux de `XMLReader` compte les nœuds et vérifie la profondeur des éléments un nœud à la fois, sans garder
  d'arbre, et refuse un document qui dépasse `manifestNodes` ou `manifestDepth` au nœud qui dépasse le budget, avant que
  le DOM n'en construise quoi que ce soit : un manifeste qui tient dans ses octets ne peut pas devenir plus de nœuds que
  le budget ;
- un document qui déclare un type de document ou une entité est refusé, de sorte qu'aucune entité — interne, externe ou
  imbriquée pour s'expanser — n'est jamais résolue : ni une XXE ni une bombe d'expansion d'entités ne peut atteindre
  l'analyseur ;
- l'analyseur s'exécute avec `LIBXML_NONET`, sans jamais atteindre le réseau, et ses erreurs sont recueillies puis
  effacées, ce qui laisse l'état d'erreur de libxml tel qu'il était ;
- la profondeur des éléments ou des blocs et leur nombre sont bornés par `depth` et `items`, comptés à mesure de la
  lecture ;
- les fichiers et les dépendances des ressources SCORM sont bornés par `references`, et ce que leur résolution lit par
  `referenceBytes`, compté avant chaque résolution : un long `xml:base` répété par des milliers de fichiers est refusé ;
- un identifiant est borné à 255 octets, une URL cmi5 et une IRI xAPI à 2 048, un texte à 4 096 caractères, les textes
  d'une activité xAPI à 32 langues, et un élément de séquencement de plus de 64 Kio n'est pas conservé en XML ;
- un lancement xAPI est un fichier du paquet, vérifié comme tout chemin, ou une adresse absolue `http` ou `https` lue par
  `phil/url` — jamais `javascript:`, `data:`, une adresse avec un nom d'utilisateur et un mot de passe, ni une adresse
  IP ;
- le séquencement qu'une activité déclare est borné à 32 règles d'un même moment, 32 règles de cumul, 16 conditions par
  règle, 64 objectifs et 16 correspondances par objectif, et une expression de prérequis de SCORM 1.2 à 4 096 octets et
  32 niveaux d'imbrication.

## L'état de séquencement

Un `SequencingState` revient du stockage de la plateforme, que les requêtes de l'apprenant ont pu atteindre :
`SequencingState::fromArray()` vérifie sa version, chaque type, chaque identifiant par rapport à l'arbre, des tentatives
jusqu'à un milliard, des durées jusqu'à 9 999 heures, des mesures de -1 à 1, l'ordre des enfants par rapport aux enfants
de leur activité, au plus 64 objectifs par activité et 10 000 objectifs globaux. Une demande de navigation est bornée par
l'arbre : le flux fait au plus deux fois plus de pas que l'arbre n'a d'activités.

## Les données de suivi de l'environnement d'exécution

Les valeurs que porte une validation SCORM viennent d'un contenu que la plateforme n'a pas écrit, par le navigateur de
l'apprenant :

- un nom d'élément fait 255 octets au plus, de lettres minuscules, de chiffres, de `_` et de `.`, avec des index de
  quatre chiffres au plus et sans zéro initial ; un index de collection au-delà du prochain libre, ou au-delà de la borne
  de la collection, est refusé ;
- une valeur est vérifiée selon le motif, la longueur en caractères et l'intervalle de son élément, et doit être en
  UTF-8 ;
- les données d'une tentative sont bornées à 1 Mio en tout, une validation à 4 000 valeurs ;
- un temps est borné à 9 999 heures, quel que soit le nombre de chiffres qu'il écrit.

## Ce que la bibliothèque ne fait jamais

- Elle n'écrit jamais un fichier du paquet sur le disque, ni n'en nomme un d'après le paquet : l'appelant stocke où il
  veut les chaînes que `read()` renvoie, avec les chemins que la bibliothèque a vérifiés.
- Elle ne récupère jamais une URL qu'un manifeste nomme, ni ne résout une entité externe.
- Elle n'exécute, n'évalue ni ne désérialise jamais rien de ce que contient un paquet.
- Elle ne garde aucun état entre deux lectures : `PackageReader` et les lecteurs sont immuables, et un `ZipPackage`
  appartient à une seule lecture. Le `Sequencer` ne garde rien entre deux requêtes : l'état entre et sort avec chacune. Un
  `CmiData` appartient à une seule tentative ; les définitions du modèle de données sont construites une fois par
  processus, les mêmes pour chaque requête.

## Temps et mémoire

Le temps d'une lecture croît avec la taille du paquet, jamais avec son carré : l'archive est vérifiée entrée par entrée,
et le manifeste lu deux fois, une fois par le passage en flux qui le compte et une fois dans un arbre. Un manifeste
entier est gardé en mémoire pendant sa lecture, ce que bornent `manifestBytes` et `manifestNodes` ; un fichier est gardé
en mémoire une fois lu, ce que borne `entryBytes`. Une demande du séquenceur croît avec la taille de l'arbre : chaque
cumul lit les enfants de chaque activité sur le chemin jusqu'à la racine. Les bancs d'essai de [Tests](testing.md)
mesurent un manifeste de mille éléments, une archive de mille entrées, et des demandes du séquenceur sur un arbre de mille
activités.
