<!-- phil-dev source-sha256=57a399462cdc4c5b62f4bb4025f58643c0431356f31526abb2fcadc24d443241 -->
# Transferts

Un transfert a trois temps : le site source exporte un paquet, le site cible en prévisualise l'import, puis
l'exécute. Entre les deux premiers, le paquet voyage comme fichier ou comme réponse de l'API du site source.

## Éléments

Un élément est un enregistrement du site source tel qu'il voyage : une page, un fichier média, un auteur, un terme. Il
a :

- **une référence**, `ItemRef` : son type, de 1 à 32 lettres ASCII minuscules, chiffres, `_` ou `-`, et son
  identifiant sur le site source, de 1 à 191 octets d'UTF-8 imprimable. L'identifiant est celui du site source, propre
  et stable : c'est par lui que le site cible reconnaît, au transfert suivant, un élément qu'il a déjà reçu ;
- **des champs** : ce dont le site cible a besoin pour rebâtir l'enregistrement, tels que JSON les porte — des noms de
  1 à 100 lettres ASCII, chiffres, `_`, `.` ou `-`, des valeurs null, booléens, entiers, flottants finis, chaînes UTF-8,
  et des listes ou tables de ceux-ci, imbriquées sur 16 niveaux au plus. La bibliothèque n'en lit aucun, sinon pour
  réécrire les liens de leurs chaînes ;
- **des références** : les autres éléments vers lesquels il pointe, mille au plus, chacun gardé une fois ;
- **une adresse**, s'il en a une : son adresse publique sur le site source ;
- **un fichier média**, pour un élément média : son nom, son type de média, sa taille et son SHA-256.

## Le site source et ses adresses

`Origin` nomme le site source : un identifiant de 1 à 100 lettres ASCII minuscules, chiffres, `.` ou `-`, sous lequel
le site cible retient ce qu'il a reçu, et d'une à huit adresses de base, comme `https://site-a.example` et
`https://media.site-a.example/uploads`. Une adresse sous l'une d'elles appartient au site source.

Les adresses sont lues par phil/url, comme un navigateur les lit, et comparées par leur clé : schéma, hôte et port en
minuscules, le chemin avec ses segments `.` et `..` résolus et sans sa barre oblique finale, sans requête ni fragment.
`https://Site-A.example/p/1/` et `https://site-a.example/p/1` sont la même page. Une adresse de base avec une requête
ou un fragment est refusée ; `localhost` et les noms sous `.localhost` aussi, à moins que l'application ne les
permette, en développement et dans ses tests.

## Paquets

`Exporter::export()` bâtit un paquet à partir des racines choisies : il charge chacune depuis le site source, puis les
éléments vers lesquels elles pointent, niveau par niveau, jusqu'à la profondeur demandée — 3 par défaut, 10 au plus, 0
pour les racines seules —, chacun une fois, avec les octets de leurs fichiers médias. Une racine que le site source ne
donne pas est refusée ; une référence qu'il ne donne pas est laissée de côté. L'export s'arrête, refusé, au-delà de sa
limite d'éléments, 10 000 par défaut et au plus, ou de son budget d'octets, 64 Mio par défaut et au plus : les fichiers
médias en base 64, tels que le document les porte. Chaque fichier est compté à sa taille déclarée avant d'être lu, et
`bytesOf()` n'en lit pas plus, pour qu'un gros export ne remplisse jamais la mémoire du site source.

Un `TransferPackage` refuse les parties qui ne s'accordent pas : de 1 à 10 000 éléments, chacun une fois ; des racines
parmi eux, chacune une fois ; chaque adresse sur le site source et tenue par un seul élément ; les octets de chaque
fichier média présents et conformes à sa taille et à son SHA-256 ; aucun octet qu'aucun fichier ne déclare. Une
référence à un élément que le paquet ne contient pas est permise.

`PackageJson::encode()` écrit un paquet en un seul document JSON, format `phil-content-transfer`, version 1, les
octets des fichiers médias en base 64, et refuse celui que son lecteur ne lirait pas : 64 Mio par défaut.
`PackageJson::decode()` en lit un sans lui faire confiance : 64 Mio au plus par
défaut, imbriqué sur 21 niveaux au plus, de ce format et de cette version, chaque partie vérifiée comme le paquet
vérifie ce que l'application lui donne. Tout le reste lève `InvalidPackage`, dont le message dit ce qui est refusé.

## Règles

Les `Rules` disent ce que devient chaque élément vers lequel pointent les racines. Les racines sont toujours copiées.

| Stratégie | L'élément |
|---|---|
| `Copy` | Vient avec : créé, ou mis à jour s'il a déjà été reçu. Ses références sont suivies. |
| `Attach` | Est l'enregistrement du site cible — celui déjà reçu, ou celui que donne `find()`. Manquant s'il n'y en a pas. |
| `AttachOrCopy` | Comme `Attach`, mais copié quand le site cible n'en a pas. |
| `Skip` | Reste derrière. |

`Rules::defaults()` copie tout ; `withKind()` et `withItem()` choisissent une stratégie par type ou par élément, celle
de l'élément l'emportant sur celle de son type, qui l'emporte sur celle par défaut. `keepingExisting()` garde un
élément déjà reçu tel que le site cible l'a, au lieu de le mettre à jour. Un élément rattaché, gardé ou laissé n'a pas
ses références suivies : l'enregistrement du site cible a déjà les siennes.

## L'aperçu

`Planner::plan()` n'écrit rien. À partir des racines, il suit les références de chaque élément à écrire, chaque
élément une fois, et donne un `TransferPlan` : une `Step` par élément, les racines d'abord, puis dans l'ordre où les
références sont suivies.

| Action | Sens |
|---|---|
| `Create` | L'élément est créé sur le site cible. |
| `Update` | L'élément, déjà reçu et toujours là, est mis à jour. |
| `Keep` | L'élément, déjà reçu, est gardé tel que le site cible l'a. |
| `Link` | L'élément est l'enregistrement du site cible : un élément rattaché, ou un élément que le paquet ne contient pas mais que le site cible a déjà reçu. |
| `Skip` | L'élément reste derrière, selon les règles. |
| `Missing` | L'élément devait être rattaché, mais le site cible n'en a pas. |
| `Unresolved` | L'élément est pointé, absent du paquet, et jamais reçu. |

Un élément déjà reçu mais supprimé depuis sur le site cible est créé de nouveau. Le plan liste aussi les
`RemainingLink` : dans les champs de chaque élément à écrire, les adresses du site source qu'aucun élément arrivant n'a,
pour que l'éditeur voie quels liens pointeront encore là. Un élément gardé ou relié n'est pas lu : le site cible a son
propre texte, qui peut encore contenir des adresses du site source. Cherchez-les sur le site cible.

## L'import

`Importer::apply()` exécute un plan tel quel, en deux passes :

1. Les éléments à créer sont créés, les dernières étapes d'abord, pour que les médias et les éléments pointés passent
   en général avant les pages qui pointent vers eux. Chacun reçoit ses champs aux liens réécrits vers ce qui existe
   déjà, et ses références avec leur identifiant sur le site cible, null pour celles pas encore créées. Chacun est
   inscrit dans la table des correspondances dès sa création.
2. Dans l'ordre du plan, les éléments à mettre à jour le sont, et un élément créé à la première passe est mis à jour
   une fois de plus si des liens ou des références créés après lui changent ce qu'il a reçu.

Les éléments rattachés sont aussi inscrits dans la table des correspondances. Le `TransferReport` donne chaque étape
avec son identifiant sur le site cible, et les liens laissés tels quels, ceux pour lesquels le site cible n'a donné
aucune adresse compris.

Ce que lance le site cible n'est pas intercepté. La table des correspondances contient déjà ce qui a été créé : un
nouveau plan, bâti après l'échec, le met à jour au lieu de le copier deux fois. Bâtissez aussi un nouveau plan quand le
site cible a pu changer depuis l'aperçu.

## Liens

`LinkRewriter` trouve les adresses du site source dans les chaînes des champs d'un élément, à toute profondeur, quel
que soit le format du texte — HTML, Markdown, texte brut. Une adresse est une adresse de base du site source, son
schéma et son hôte dans n'importe quelle casse, suivie des caractères que contient un chemin ; elle s'arrête à une
requête ou à un fragment, qui restent tels quels après la nouvelle adresse. Un point, un deux-points ou un point
d'exclamation qui termine une adresse appartient à la phrase. Une adresse de base doit être suivie d'une barre
oblique, d'une requête, d'un fragment ou d'un caractère qu'aucun chemin ne contient : `https://site-a.example.org`
n'est pas sur `https://site-a.example`. Les noms des champs et les clés de leurs tables ne sont jamais réécrits.

Une adresse dont la clé est l'adresse d'un élément qui arrive sur le site cible devient l'adresse de l'enregistrement
là-bas, telle que la donne `addressOf()`. Toute autre adresse du site source reste telle quelle et est signalée. Des
pages distinguées par leur seule requête, comme `/?p=12`, sont une seule page pour la bibliothèque.

## Confiance

Un paquet vient d'un autre site. La bibliothèque refuse un document hors de ses bornes ou dont les parties ne
s'accordent pas, et n'évalue jamais ce qu'elle lit ; elle vérifie aussi chaque identifiant que le site cible lui rend.
Ce qui reste à l'application :

- qui peut exporter quoi — le site source ne donne que les éléments que le membre peut lire — et qui peut importer ;
- les champs, que le site cible valide comme toute entrée : ils peuvent contenir tout ce qu'une chaîne contient,
  balisage compris, et ne sont affichés qu'après le nettoyage propre au site cible ;
- les octets des fichiers médias, dont le site cible vérifie le type déclaré avant de les servir ;
- aller chercher un paquet dans l'API d'un autre site, par un client qui refuse les adresses privées, comme celui de
  phil/safe-http ;
- les données personnelles qu'un paquet peut porter, comme le nom d'un auteur, selon les règles de confidentialité du
  site cible.
