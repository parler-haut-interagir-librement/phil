<!-- phil-dev source-sha256=c25502712462220866d5b2742d8d475324057ae46dbbf460b33473de76457ea3 -->
# La connexion de chaque locataire

## Une connexion, réécrite à son ouverture

`TenantDatabaseMiddleware` enveloppe le pilote de la connexion configurée. Chaque fois que la connexion s'ouvre, son
pilote demande ses paramètres à `TenantDatabaseRouter` : ceux de la connexion partagée tels que configurés, ou, pour un
locataire dédié, les mêmes paramètres avec le nom de base du locataire — et le compte, l'hôte et le port de
`TenantCredentials` quand il les donne. Rien n'est décidé à la compilation du conteneur : le service de connexion est
celui que DoctrineBundle déclare, et un locataire ajouté à l'exécution n'exige aucun déploiement.

Un primaire et ses réplicas arrivent au pilote un nœud à la fois : chaque nœud s'ouvre sur la base du locataire.

## Suivre le locataire actif

`TenantConnectionSwitch` est une activation de locataire de `phil/tenancy-bundle` : `TenantContext` l'appelle chaque
fois qu'une requête, un message ou une commande entre dans un locataire et en sort.

| Événement | Ce qui se passe |
|---|---|
| Un locataire est entré | Son emplacement est lu dans `TenantPlacement`. S'il est dans une autre base que la connexion, la connexion est fermée et routée vers elle ; elle s'ouvre sur la nouvelle base à la requête suivante. |
| Le même locataire est entré de nouveau | Rien. |
| Un autre locataire de la même base est entré | La connexion reste ouverte ; les gestionnaires d'entités sont vidés. |
| Le locataire est quitté | La connexion revient à la base partagée, où le filtre Doctrine ne montre rien sans locataire. |
| La fin d'une requête, d'une commande ou d'un message | Une transaction encore ouverte est annulée, puis le locataire est quitté (voir [Les *workers*](#les-workers)). |
| `kernel.reset` | La même chose que quitter : la requête suivante d'un *worker* commence dans la base partagée. |

L'emplacement est lu à chaque entrée, jamais conservé : une fois un locataire déplacé, la requête, le message ou la
commande suivante le trouve dans sa nouvelle base, dans chaque processus.

## Transactions

Une transaction appartient à la base où elle a commencé. Entrer dans un locataire d'une autre base pendant qu'une
transaction est ouverte lance `TenantSwitchInTransaction` avant que rien ne change : le locataire d'avant reste actif, sur
sa connexion et dans sa transaction. Validez ou annulez d'abord. Un locataire de la même base est entré dans la transaction.

Une transaction encore ouverte quand une requête, une commande ou un message se termine est annulée par
`RollBackOpenTransactions`, avant que le locataire soit quitté (voir [Les *workers*](#les-workers)).

Quitter un locataire alors qu'une transaction est encore ouverte ne peut pas être refusé — cela se produit dans un
`finally` et à `kernel.reset` — ; la connexion d'une base dédiée est donc fermée avec la transaction, que le serveur
annule, et un avertissement est journalisé.

## La table d'identité

Chaque changement de locataire vide les gestionnaires d'entités dont la connexion est celle qui est gérée.
`EntityManager::find()` lit la table d'identité avant la base : sans ce vidage, une entité chargée pour un locataire
serait remise au suivant qui demande la même clé, d'où qu'elle vienne. Un gestionnaire d'entités sur une autre
connexion est laissé tranquille.

Les changements non synchronisés avant un changement de locataire sont écartés avec la table d'identité : synchronisez
dans le locataire.

Le cache de second niveau de Doctrine ne nomme pas la base dans ses clés : une entité que tous les locataires partagent,
mise en cache depuis une base, serait retournée dans une autre où sa ligne peut différer. Tenez-en éloignées les entités
de cette connexion, à moins que leurs lignes ne soient les mêmes dans chaque base.

## Les *workers*

Un *worker* FrankenPHP, un *worker* Messenger ou une console de longue durée sert une unité de travail après l'autre
dans le même processus, avec les mêmes services. Le routeur et l'aiguillage gardent la base courante, et rien d'autre
n'est conservé entre les unités de travail. Chaque unité de travail se termine en deux étapes.

### À la fin : terminate

`RollBackOpenTransactions` termine chaque unité de travail :

| Unité de travail | Où elle se termine |
|---|---|
| Une requête | À `kernel.terminate`, après l'envoi de la réponse, après les écouteurs propres à l'application (priorité `-2048`). |
| Une commande | À `console.terminate`, avant que `phil/tenancy-bundle` quitte le locataire de la commande. |
| Un message consommé par un *worker* | Dans `RollBackOpenTransactionsMiddleware`, une fois le message traité ou échoué, dans le processus qui l'a traité, avant que le *middleware* du locataire quitte le locataire. |

Pour la connexion qui suit le locataire, et pour `phil_tenancy_database.store_connection` quand le bundle la déclare :

1. Une transaction encore ouverte est annulée, autant de fois qu'elle est imbriquée, et un avertissement est journalisé.
   L'avertissement nomme le locataire, l'actif ou celui dont le message portait l'estampille, et rien d'autre : ni
   instruction, ni ligne, ni hôte, ni compte.
2. Une connexion qui ne peut pas annuler, comme une connexion que le serveur a coupée, est fermée : le serveur annule ce
   qu'il avait d'ouvert, et l'instruction suivante ouvre une nouvelle connexion.
3. Une connexion jamais ouverte dans le processus n'est pas créée ; une connexion sans transaction, ou fermée, est
   laissée telle quelle.

Ensuite, le locataire est quitté — par l'écouteur pour une requête ou une commande, par le *middleware* du locataire de
`phil/tenancy-bundle` pour un message : la connexion revient à la base partagée et les gestionnaires d'entités de la
connexion sont vidés. Une requête qui lance une exception au milieu d'une transaction ne laisse donc ni ses écritures
ni ses verrous à la suivante, ce que `kernel.reset` seul n'atteindrait qu'au début de la requête suivante.

Une connexion sans validation automatique commence une nouvelle transaction après chaque annulation : son travail non
validé à la fin de l'unité de travail est écarté.

### Au début : reset

`kernel.reset` s'exécute quand la requête suivante commence. Le routeur, l'aiguillage et le contexte de locataire de
`phil/tenancy-bundle` sont réinitialisés, ce qui ramène encore une fois la connexion à la base partagée, et la
connexion du stockage est fermée, pour qu'un *worker* ne lise jamais par une connexion que le serveur a coupée pendant
qu'il attendait. La requête, le message ou la commande suivante commence sur la base partagée, avec des gestionnaires
d'entités propres et aucune transaction.

## Messenger

Un message ne porte que la référence du locataire, dans l'estampille de `phil/tenancy-bundle`, jamais un nom de base
ni des identifiants. Le *worker* entre dans le locataire de chaque message reçu, et la connexion suit son emplacement
tel qu'il est quand le message est traité, non tel qu'il était à l'envoi. Avec `RefuseUnavailableTenantMiddleware`, un
message d'un locataire suspendu lance `TenantDatabaseUnavailable` et est réessayé par la stratégie de nouvelle tentative
du transport.

`RollBackOpenTransactionsMiddleware` porte le `#[AsMessageMiddleware(bus: '*')]` de Messenger, après le *middleware* du
locataire de `phil/tenancy-bundle` et avant celui de Doctrine, pour que `doctrine_transaction` valide ou annule d'abord sa
propre transaction. Il agit sur les messages qu'un *worker* a consommés, qui portent le `ConsumedByWorkerStamp` de
Messenger ; un message réparti, ou reçu du transport `sync://` dans une requête ou une commande, s'exécute dans la
transaction de cette requête ou de cette commande, qui la termine.

### La file reste hors de la connexion qui suit le locataire

Un transport Doctrine sur la connexion qui suit le locataire, `doctrine://default` avec la `connection` par défaut,
écrirait chaque message dans la base du locataire où il a été envoyé : le message d'un locataire dédié aboutit dans la
base de ce locataire, où le *worker*, qui lit la base partagée, ne le trouve jamais, et `auto_setup` y crée au passage
une table de messages. Le bundle décore la fabrique de transports Doctrine de DoctrineBundle,
`RefuseTenantConnectionTransport`, qui refuse de construire un tel transport avec `QueueFollowsTenant`. Le refus vient
dès que le transport est construit, avant toute écriture : au démarrage d'un *worker* ou de
`messenger:setup-transports`, ou au premier message qui lui est envoyé. Le DSN est lu tel que la fabrique le reçoit :
un transport dont le DSN vient d'une variable d'environnement est vérifié lui aussi.

Mettez la file sur une connexion à elle sur la base partagée, que le bundle laisse tranquille, ou sur Redis :

```yaml
doctrine:
    dbal:
        connections:
            default: { url: '%env(DATABASE_URL)%' }      # follows the tenant
            messenger: { url: '%env(DATABASE_URL)%' }    # the queue, always on the shared database

framework:
    messenger:
        transports:
            async: 'doctrine://messenger'                # or '%env(MESSENGER_TRANSPORT_DSN)%' on Redis
```

Le message garde le tampon du locataire : le *worker* entre dans le locataire de chaque message qu'il reçoit, quelle
que soit la base du locataire.

### `messenger:consume --concurrency`

Avec `--concurrency=N`, le *worker* est un processus parent qui récupère les messages et confie chacun à l'un d'au plus N
processus enfants ; chaque enfant démarre toute l'application et exécute le bus. Les deux bouts d'un message sont dans
des processus différents :

| Où | Ce qui s'y exécute |
|---|---|
| L'enfant | Le bus : le *middleware* du locataire, `RefuseUnavailableTenantMiddleware`, `RollBackOpenTransactionsMiddleware`, le *middleware* de Doctrine et les *handlers* ; la réinitialisation des services après chaque message par défaut, tous les N messages avec `--no-reset=N`, jamais avec `--no-reset`. |
| Le parent | `WorkerMessageHandledEvent`, `WorkerMessageFailedEvent`, l'accusé de réception au transport et la nouvelle tentative. |

La fin d'un message est donc dans le bus lui-même : l'enfant annule ce que les *handlers* ont laissé ouvert et quitte le
locataire avant de prendre son message suivant, quel que soit le locataire de ce message, et quoi que dise `--no-reset`.
`ConcurrencyPoolTest` exécute deux enfants de cette sorte sur des messages de deux locataires mêlés, sans aucune
réinitialisation, et trouve chaque ligne dans le locataire de son propre message.

La façon de répartir les messages entre des *workers*, et les limites à leur donner, est dans `doc/integrations.md` de
`phil/tenancy-bundle`, sous « Workers and `--concurrency` ».

Chaque enfant ouvre ses propres connexions : la connexion qui suit le locataire, et la connexion du stockage du bundle
quand il en déclare une. Un *worker* démarré avec `--concurrency=N` détient jusqu'à N fois les connexions d'un *worker*
sans cette option, et N + 1 quand le parent en ouvre une aussi. Additionnez les *workers* de chaque hôte, par serveur de
base de données — le serveur partagé et chaque serveur qui détient des bases dédiées —, et gardez la somme sous la limite
de connexions du serveur (`max_connections` sur PostgreSQL et MySQL), à côté de ce que détiennent les serveurs web.
Surveillez les connexions ouvertes par serveur, non par application : un locataire dédié déplacé vers un autre serveur
y déplace ses connexions.

## Le cache

Les pools de cache de `phil/tenancy-bundle` sont limités par la référence du locataire, non par sa base : un locataire
qui se déplace garde son cache, qui correspond toujours à ses données, copiées telles quelles.

## Sécurité de ligne

Pour la base partagée, la sécurité de ligne de PostgreSQL que propose `phil/tenancy-bundle` reste une seconde barrière
derrière le filtre Doctrine : sa variable de session est posée sur chaque connexion que la connexion gérée ouvre,
dédiée ou partagée, et une base dédiée peut activer les mêmes politiques. Les connexions d'un déplacement sont ouvertes
dans le locataire, si bien que les politiques laissent passer ses lignes.
