<!-- phil-dev source-sha256=9eec2e69f85676cc183fadacf536308559ef89bd81e31281f3d7995bd3d70b47 -->
# Déplacer un locataire

```sh
bin/console phil:tenancy:database:move retail tenant_retail      # to a database of its own
bin/console phil:tenancy:database:move retail shared             # back to the shared database
bin/console phil:tenancy:database:move retail tenant_retail --keep-source
bin/console phil:tenancy:database:move retail tenant_retail --purge=shared   # the rows left in the database before
```

Un locataire passe de la base partagée à une base à lui, revient, ou passe entre deux bases dédiées. La cible doit
exister et être migrée au préalable : `phil:tenancy:database:create` crée et migre la base d'un locataire déjà placé
là, de sorte qu'une base qu'aucun locataire n'utilise encore se prépare avec les outils du serveur et les migrations de
l'application. Le service d'emplacement doit implémenter `PlacementStore`, par lequel le déplacement enregistre le
nouvel emplacement : `placement: dbal` en donne un, sur une table de la base partagée ([Emplacements et suspensions
dans la base de données](stores.md)). Avec les emplacements de `dedicated`, que la configuration fixe, le déplacement
est refusé avant que rien ne soit copié.

## Les étapes

1. **Le déplacement prend le verrou du locataire**, puis lit son emplacement. Un second déplacement du même locataire est
   refusé pendant que le premier s'exécute. Le verrou est tenu par le serveur de la base partagée, `GET_LOCK()` sur MySQL
   et MariaDB, un verrou consultatif sur PostgreSQL, sur une connexion à lui : un processus qui meurt le relâche.
2. **Les tables autour du locataire sont vérifiées.** Une table qui n'est pas limitée au locataire, mais dont les lignes
   référencent les siennes, arrête le déplacement ([Limites](#limites)).
3. **Le locataire est suspendu.** Ses requêtes reçoivent un `503`, et ses messages attendent la nouvelle tentative. Le
   déplacement attend ensuite `move.drain` secondes, 30 par défaut, que les requêtes et les messages déjà commencés se
   terminent.
4. **Ses lignes sont copiées.** Dans une transaction sur la cible, les lignes du locataire qu'un déplacement antérieur
   y a laissées sont supprimées, puis chaque table du locataire est copiée, dans l'ordre du plan de copie. Sur
   PostgreSQL, la séquence de chaque clé générée est avancée jusqu'à la plus grande clé, jamais reculée.
5. **La copie est vérifiée.** Dans une transaction de la source qui verrouille chaque ligne lue, chaque table est relue,
   dans la source et dans la cible, ligne par ligne dans l'ordre de sa clé, et les deux sont comparées par un SHA-256 de
   chaque colonne de chaque ligne.
6. **L'emplacement est enregistré** dans le `PlacementStore`, une fois que le verrou du déplacement et l'emplacement lu
   au début sont retrouvés inchangés.
7. **La source est vidée** des lignes du locataire, sauf avec `--keep-source`, et sa transaction se termine : une écriture
   sur une ligne copiée, arrivée depuis la comparaison, a attendu au lieu de se perdre. Si cela échoue, le locataire est
   déjà servi depuis sa cible : les lignes restées dans la source sont seulement inutilisées, et un avertissement est
   journalisé.
8. **La source est relue une fois.** Les lignes du locataire qui s'y trouvent viennent d'une écriture qui attendait : la
   commande les énumère, et les laisse là.
9. **Le locataire est repris.**

Tant que l'emplacement n'est pas enregistré, tout échec annule le déplacement : l'ancien emplacement est enregistré de
nouveau, les lignes copiées dans la cible sont supprimées, et le locataire est repris dans sa source, inchangé. La
commande affiche pourquoi et se termine par `1`. Quand le verrou a été perdu, ou que l'emplacement a été changé par autre
chose, les lignes copiées restent dans la cible, où elles peuvent être celles d'un autre déplacement, et une erreur est
journalisée : le prochain déplacement vers cette base les remplace.

## Avant un déplacement

La suspension arrête les requêtes et les messages qui arrivent ; `move.drain` laisse du temps à ceux déjà commencés.
Réglez-le sur le plus long qui écrit, et arrêtez ce qui ne passe ni par les unes ni par les autres : les tâches
planifiées, les *workers* d'autres applications, les commandes en cours dans le locataire. Rien d'autre n'empêche l'un
d'eux, déjà dans la base du locataire, d'y écrire après le déplacement.

## Arrêter et reprendre

SIGINT et SIGTERM arrêtent le déplacement quand l'extension `pcntl` est installée. Tant que l'emplacement n'est pas
enregistré, le déplacement est annulé ; ensuite, il est terminé. Dans les deux cas, la commande se termine par 128 plus
le signal, `143` pour SIGTERM.

Un processus tué pendant un déplacement laisse le locataire suspendu. Relancez la même commande :

- quand l'emplacement n'était pas enregistré, le déplacement recommence ;
- quand il l'était, la commande reprend le locataire et le dit. La source peut encore contenir ses lignes : supprimez-les
  avec `--purge`.

## Purger une ancienne base

`--purge=<base>` ne déplace rien. L'option supprime les lignes que le locataire a laissées dans cette base, gardées par
`--keep-source` ou par un déplacement interrompu ; la cible est la base où vit maintenant le locataire, nommée pour le
confirmer. Le locataire y a vécu depuis, donc les deux ne sont pas comparées : les lignes de l'ancienne base dont la clé
manque dans la base actuelle sont comptées. S'il y en a, supprimées depuis ou jamais copiées, la commande les énumère et
demande confirmation ; sans interaction, rien n'est supprimé.

La source et la cible sont lues et écrites par deux connexions à elles, ouvertes avec les paramètres de la connexion
gérée fixés sur chaque base, dans le locataire, et fermées à la fin.

## Le plan de copie

`CopyPlan` lit les tables d'un locataire dans le mappage de `entity_manager` :

1. la table de chaque entité racine marquée `#[TenantScoped]`, après les tables limitées au locataire que sa propre
   table référence, les égalités départagées par l'ordre de leurs noms ;
2. la table de chaque sous-classe d'une hiérarchie jointe, après celle de son parent, atteinte par la clé de la racine ;
3. la table de jointure de chaque association many-to-many qu'une entité limitée au locataire possède, atteinte par la
   clé du propriétaire.

La suppression se fait dans l'autre sens.

## Limites

- **Des clés uniques d'une base à l'autre.** Une ligne garde sa clé. Un locataire déplacé dans une base où un autre
  locataire détient déjà la même clé — des clés entières générées par chaque base — échoue sur la contrainte d'unicité,
  et le déplacement est annulé. Des clés uniques partout, comme des UUID ou des ULID, se déplacent librement.
- **Les références entre tables limitées au locataire doivent être acycliques.** Des tables qui se référencent
  mutuellement ne peuvent pas être ordonnées : le plan les refuse avec `TenantNotCopyable`. Une table qui se référence
  elle-même est ordonnée par sa clé, ce qui place généralement un parent en premier.
- **Une colonne pour atteindre un locataire.** Une sous-classe jointe ou une table de jointure est atteinte par une clé
  d'une seule colonne ; une clé de plusieurs colonnes est refusée.
- **Seulement ce que le mappage connaît.** Les tables qui ne sont pas limitées au locataire ne sont pas copiées :
  chaque base contient ses propres données de référence.
- **Aucune ligne hors du locataire qui référence les siennes.** Une entité sans `#[TenantScoped]` associée à une entité
  limitée au locataire, une association many-to-many qu'elle possède, ou une table dont une clé étrangère vise celles du
  locataire, mappée ou non, n'est pas copiée, et vider la source supprimerait ses lignes en cascade, les changerait ou
  échouerait. Le déplacement est refusé avec `TenantNotCopyable`, qui nomme les tables, avant que le locataire ne soit
  suspendu. Limitez-les au locataire, ou déplacez avec `--keep-source`. Une cible qui contient déjà des lignes du
  locataire est refusée aussi, même avec `--keep-source`, puisque ces lignes sont remplacées ; `--purge` de même.
- **Indexez la colonne du locataire.** Sur MySQL et MariaDB, une table sans index sur elle est verrouillée en entier
  pendant qu'elle est comparée et vidée, pour tous les locataires.
- **MySQL, MariaDB et PostgreSQL.** Un autre serveur n'a aucun de ces verrous, et le déplacement est refusé. Sur
  PostgreSQL, le verrou demande une connexion directe, ou un regroupeur en mode session. `GET_LOCK()` est propre à un
  nœud : sur une grappe Galera, lancez les déplacements d'un locataire par un seul nœud.
- **Un serveur par déplacement.** La source et la cible sont lues avec la plateforme de la connexion partagée.

## Le cache, Messenger et les migrations

Le cache du locataire reste valide : il est limité par la référence du locataire, et les données n'ont pas changé. Les
messages qui ont attendu pendant le déplacement sont traités, une fois le locataire repris, dans sa nouvelle base. La
prochaine exécution de `phil:tenancy:database:migrate` migre la base où se trouve le locataire maintenant.
