<!-- phil-dev source-sha256=43e6a9f174a165ae78d4054e798f3c83ed29a4263911ab82d979aa0cc54ad4e1 -->
# Intégrations

Ce que le bundle branche autour d'`ActiveTenant` : le contexte du locataire, l'écouteur de requêtes, le changement,
l'argument `#[CurrentTenant]`, Messenger, la console et Twig. Le locataire de chaque hôte, les boutiques,
l'authentification par locataire et le courrier par locataire ont chacun leur page : [hosts-and-shops.md](hosts-and-shops.md),
[authentication.md](authentication.md) et [mail.md](mail.md).

## Le contexte du locataire

`Application\TenantContext` contient le locataire dans lequel agit l'unité de travail courante : une requête, un
message, une commande. `ActiveTenant` décide dans quel locataire agit un compte ; le contexte garde cette décision
pour le code qui s'exécute ensuite.

| Méthode | Comportement |
|---|---|
| `current(): ?TenantId` | Le locataire actif, ou `null` |
| `require(): TenantId` | Le locataire actif ; lance `NoActiveTenant` quand il n'y en a pas |
| `enter(TenantId $tenant): void` | Rend le locataire actif et appelle `activate()` sur chaque activation ; quand une activation gardée refuse, rien ne change et le refus est lancé ; quand l'une échoue, chaque activation est désactivée, aucun locataire n'est actif, et l'échec est lancé de nouveau |
| `leave(): void` | Ne rend aucun locataire actif et appelle `deactivate()` sur chaque activation, toutes même quand l'une échoue ; le premier échec est lancé une fois qu'elles sont toutes atteintes |
| `within(TenantId $tenant, callable $work): mixed` | Exécute le travail dans le locataire, puis revient au locataire actif auparavant, ou à aucun, même quand le travail lance une exception ou que le locataire ne peut être atteint ; un locataire refusé ne change rien, et un retour refusé se termine sans locataire |

On quitte le contexte entre les requêtes (`kernel.reset`) : un serveur de longue durée ne transporte donc jamais un
locataire d'une requête à la suivante.

### Activations

Une activation suit le contexte : `Application\Contract\TenantActivation`, avec `activate(TenantId)` et `deactivate()`.
Le bundle en fournit une, `DoctrineTenantActivation`. Elle règle le locataire sur le filtre `phil_tenancy` de chaque
gestionnaire d'entités où il est activé et, à la sortie, réactive le filtre à neuf : une nouvelle instance, sans
locataire, qui ne correspond à aucune ligne liée à un locataire. Un gestionnaire dont le filtre est désactivé ou
suspendu pour un travail entre locataires est laissé tranquille.

Ajoutez les vôtres pour tout ce qui suit le locataire : un espace de noms de cache, un contexte de journal, un préfixe
de stockage. Tout service qui implémente l'interface reçoit l'étiquette `phil_tenancy.activation` par configuration
automatique :

```php
final readonly class TenantLogContext implements TenantActivation
{
    public function __construct(private TenantLogProcessor $processor) {}

    public function activate(TenantId $tenant): void { $this->processor->tenant = $tenant->value; }

    public function deactivate(): void { $this->processor->tenant = null; }
}
```

Une activation qui ne peut pas suivre tous les changements implémente `Application\Contract\GuardedActivation`, qui
ajoute `assertCanActivate(TenantId)`. Le contexte interroge chaque activation gardée avant d'en changer aucune : une
exception lancée là laisse actif le locataire d'avant, avec ses entités, sa connexion et sa transaction.
`DoctrineTenantActivation` refuse ainsi [le travail pas encore écrit](doctrine-filter.md#le-travail-pas-encore-écrit). La
sortie d'un locataire n'est jamais soumise à cette question : `deactivate()` doit toujours réussir.

## L'écouteur de requêtes

`Infrastructure\Http\ResolveActiveTenant` s'exécute sur chaque requête principale, sur `kernel.request`, sans priorité
propre. Son étiquette le place après `router_listener`, pour que la route soit connue, et après `security.firewall`
(ou `debug.security.firewall`, son remplaçant traçable en débogage), pour que les locataires atteignables puissent
lire le compte authentifié. Un écouteur de l'application qui doit s'exécuter avant ou après lui nomme
`ResolveActiveTenant::class` dans son propre `before` ou `after`.

| Résolution | Ce que fait l'écouteur |
|---|---|
| `Outcome::Active` | Entre dans le locataire : le filtre est réglé avant la première requête |
| `Outcome::SelectionRequired`, avec `request.selector_route` | Redirige vers le sélecteur ; sur une requête sûre (`GET`, `HEAD`), avec l'URI demandée comme `target` |
| `Outcome::SelectionRequired`, sans route de sélecteur | Continue hors de tout locataire |
| `Outcome::NoneReachable` | Continue hors de tout locataire : le compte reste connecté, et les entités liées à un locataire ne correspondent à rien |

Les sous-requêtes partagent le locataire de la requête principale. La route du sélecteur, `phil_tenancy_switch` et
`request.ignored_routes` ne sont pas résolues, pour qu'un compte qui doit choisir puisse les atteindre ; elles
s'exécutent hors de tout locataire.

Les étapes que `phil/identity-provider-bundle` et `phil/terms-bundle` exigent d'un compte — le deuxième facteur, les
conditions à accepter et la déconnexion d'OpenID Connect — sont résolues, mais ne redirigent jamais vers le sélecteur
(`ResolveActiveTenant::REQUIRED_STEPS`) : le compte les termine d'abord, puis choisit son locataire. Une étape de
l'application par laquelle chaque compte doit passer, et vers laquelle le sélecteur lui-même est redirigé, s'inscrit dans
`request.ignored_routes` ; sinon, les deux se renvoient le compte sans fin.

Une requête déjà dans un locataire, celle dont l'hôte le sert, n'est pas résolue de nouveau, mais un compte connecté
doit pouvoir atteindre ce locataire (`ActiveTenant::canReach()`), quelle que soit la route : sinon l'écouteur lance une
`AccessDeniedHttpException`, un `403`. Avec les locataires atteignables et cet écouteur,
[l'authentification par locataire](authentication.md) laisse passer jusqu'à l'hôte d'un locataire une session ouverte
hors de tout locataire, sur un domaine central dont les hôtes partagent le témoin ; cette vérification la tient hors des
locataires que son compte ne peut pas atteindre. Un visiteur qui n'est pas connecté
(aucun jeton, ou un jeton sans utilisateur) reste dans le locataire de l'hôte. L'écouteur lit `security.token_storage`
quand SecurityBundle l'enregistre ; sans lui, rien ne distingue un visiteur d'un compte, et les locataires atteignables
décident pour chaque requête.

## Le changement

Le contrôleur du bundle reçoit le formulaire du sélecteur : importez sa route, puis envoyez-lui le formulaire.

```php
// config/routes/phil_tenancy.php
return static function (RoutingConfigurator $routes): void {
    $routes->import('@PhilTenancyBundle/config/routes.php');
};
```

```twig
<form method="post" action="{{ path('phil_tenancy_switch') }}">
    <input type="hidden" name="target" value="{{ app.request.query.get('target') }}">
    <select name="tenant">
        {% for tenant in reachable_tenants() %}
            <option{% if tenant == active_tenant() %} selected{% endif %}>{{ tenant }}</option>
        {% endfor %}
    </select>
    <button>Switch</button>
</form>
```

| Requête | Réponse |
|---|---|
| `POST /tenant/switch`, un `tenant` atteignable, depuis ce site | `ActiveTenant::switchTo()`, puis une redirection vers `target` |
| `target` absent ou qui n'est pas un chemin de ce site | Une redirection vers la racine du site : `//host`, `/\host`, une URL absolue ou relative, et une cible qui contient un caractère de contrôle ou une espace ne sont jamais suivis (les navigateurs retirent une tabulation ou un saut de ligne, si bien que `/<TAB>/host` serait lu comme `//host`) |
| Un locataire hors de portée, ou une référence mal formée | 403 ; le choix mémorisé reste tel qu'il était |
| Envoyée depuis un autre site | 403 |

Le formulaire n'est accepté que depuis ce site : `Sec-Fetch-Site: same-origin` quand le navigateur l'envoie, sinon un
`Origin` qui est celui du site. Cette vérification remplace un jeton CSRF pour ce formulaire ; un navigateur qui
n'envoie aucun de ces en-têtes est refusé.

## `#[CurrentTenant]`

```php
use Phil\TenancyBundle\Infrastructure\Attribute\CurrentTenant;

public function invoices(#[CurrentTenant] TenantId $tenant): Response { /* … */ }

public function home(#[CurrentTenant] ?TenantId $tenant): Response { /* … */ }
```

L'argument reçoit le locataire du contexte. Quand aucun locataire n'est actif, un argument nullable reçoit `null`, et
tout autre donne une 403.

## Messenger

`TenantMiddleware` porte l'attribut de Messenger `#[AsMessageMiddleware(bus: '*')]`, et le bundle l'enregistre
autoconfiguré : il va sur chaque bus, devant les middleware qui envoient et traitent le message, et avant les
middleware de Doctrine d'un gestionnaire d'entités, `doctrine_ping_connection`, `doctrine_close_connection`,
`doctrine_open_transaction_logger` et `doctrine_transaction`, et d'une connexion DBAL seule,
`doctrine_dbal_ping_connection`, `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger` et
`doctrine_dbal_transaction`, pour que la connexion qu'ils sondent, ferment ou sur laquelle ils ouvrent une transaction
soit celle du locataire. `TenantMiddleware::BEFORE` liste les huit. `TenantStampMiddleware`, enregistré de la même
façon, va avant `dispatch_after_current_bus` : il estampille un message du locataire dans lequel il est réparti, au
moment même où il est réparti. Rien n'est à lister.

`debug:messenger --middleware` affiche les middleware de chaque bus dans l'ordre de leur appel : l'ordre auquel le
conteneur est arrivé se lit au lieu de se supposer.

```bash
bin/console debug:messenger --middleware
```

Sur un bus dont la configuration liste les middleware de Doctrine,
`Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware` vient avant chaque entrée
`messenger.bus.<bus>.middleware.doctrine_*` et `messenger.bus.<bus>.middleware.doctrine_dbal_*`, et tous viennent
avant `send_message` et `handle_message`. Pour un bus par défaut qui liste les quatre middleware d'une connexion DBAL,
la partie de la liste qui compte se lit ainsi :

```text
Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware
messenger.bus.default.middleware.doctrine_dbal_ping_connection
messenger.bus.default.middleware.doctrine_dbal_close_connection
messenger.bus.default.middleware.doctrine_dbal_open_transaction_logger
messenger.bus.default.middleware.doctrine_dbal_transaction
messenger.bus.default.middleware.send_message
messenger.bus.default.middleware.handle_message
```

Un bus qui montre un middleware de Doctrine au-dessus du middleware du locataire est un bus dont la configuration liste
le middleware du locataire après lui : remontez-le dans la configuration de ce bus.

Un bus dont la configuration le liste le garde là où la configuration le met, pour une application qui écrit l'ordre
en entier :

```yaml
framework:
    messenger:
        buses:
            messenger.bus.default:
                middleware:
                    - Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware
```

`TenantStampMiddleware` reste sur chaque bus, devant `dispatch_after_current_bus`, que la configuration liste
`TenantMiddleware` ou non.

Pour les garder hors des bus que la configuration ne liste pas, redéfinissez les services sans autoconfiguration :

```yaml
# config/services.yaml
services:
    Phil\TenancyBundle\Infrastructure\Messenger\TenantStampMiddleware:
        autoconfigure: false
        arguments: ['@Phil\TenancyBundle\Application\TenantContext']
    Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware:
        autoconfigure: false
        arguments: ['@Phil\TenancyBundle\Application\TenantContext']
```

Listé dans la configuration d'un bus, un *middleware* vient après ceux de Messenger, `dispatch_after_current_bus`
compris : un message qu'un *handler* répartit avec `DispatchAfterCurrentBusStamp` n'est alors estampillé qu'une fois
relâché, dans un *worker* après que le locataire a été quitté. Gardez `TenantStampMiddleware` autoconfiguré là où cela
compte.

| Enveloppe | Ce que font les *middleware* |
|---|---|
| Répartie dans un locataire, sans `TenantStamp` | `TenantStampMiddleware` ajoute un `TenantStamp` avec la référence du locataire |
| Répartie dans un locataire, avec un `TenantStamp` déjà présent | Le gardent; traitée de façon synchrone, dans le locataire de celui qui l'a répartie |
| Répartie hors de tout locataire, avec un `TenantStamp` | La traitent dans ce locataire, puis reviennent à aucun |
| Répartie hors de tout locataire, sans estampille | N'ajoutent rien |
| Consommée par un *worker*, avec un `TenantStamp` | La traite dans ce locataire, puis quitte le locataire, même quand les *handlers* sont entrés dans un autre ou ont échoué |
| Consommée par un *worker*, sans estampille | La traite dans le locataire alors actif — aucun dans un *worker*, où le filtre échoue en mode fermé —, puis quitte le locataire |
| Reçue du transport `sync://`, avec un `TenantStamp` | La traite dans ce locataire, puis revient au locataire de la requête ou de la commande |
| Reçue du transport `sync://`, sans estampille | La traite dans le locataire de la requête ou de la commande |

L'estampille porte la référence sous forme de chaîne, que tout sérialiseur de transport conserve, et rien d'autre du
locataire : ni nom, ni réglage, ni donnée personnelle. Son constructeur refuse une valeur qui n'est pas une référence
valide. Un message traité de façon synchrone est traité dans le locataire de celui qui l'a réparti. L'estampille est
crue telle quelle : construisez-la à partir du locataire actif, jamais à partir de ce qu'une requête apporte.

### Les messages qu'un *handler* répartit

Un *handler* s'exécute dans le locataire de son message : un message qu'il répartit est donc estampillé de ce
locataire, qu'il aille à un transport ou soit traité tout de suite. Un message réparti avec
`DispatchAfterCurrentBusStamp` est retenu par Messenger jusqu'à ce que le message en cours soit traité;
`TenantStampMiddleware` l'estampille avant qu'il soit retenu, et dans un *worker*, qui a quitté le locataire quand
vient son tour, `TenantMiddleware` le traite dans le locataire de son estampille. Un *handler* qui entre dans un autre
locataire avec `TenantContext::within()` répartit dans celui-là.

`TenantStamp` n'est pas, à dessein, une des estampilles `PropagatedStampInterface` de Messenger : une estampille
propagée suivrait le message en cours, et un message réparti dans un autre locataire porterait la mauvaise.

Les messages restent courts et portent des identifiants : un message qui agit sur un contenu lourd porte l'identifiant
de ce contenu, ou emploie le *claim check* de Messenger, plutôt que le contenu lui-même. Un message qu'un *worker* a
consommé porte le `ConsumedByWorkerStamp` de Messenger : le *middleware* quitte le locataire une fois le message traité
ou échoué, dans le processus qui l'a traité, de sorte qu'aucun locataire n'est transporté d'un message au suivant, que
Symfony réinitialise les services entre les messages (`kernel.reset`) ou non. Le courrier mis en file dans un locataire
est envoyé dans ce locataire ([mail.md](mail.md)).

### Les *workers* et `--concurrency`

`messenger:consume --concurrency=N` fait du *worker* un processus parent qui récupère les messages et confie chacun à
l'un d'au plus N processus enfants, dont chacun démarre toute l'application. Le bus — ce *middleware*, le *middleware*
de Doctrine et les *handlers* — s'exécute dans l'enfant ; `WorkerMessageHandledEvent`, `WorkerMessageFailedEvent`,
l'accusé de réception et la nouvelle tentative s'exécutent dans le parent. L'enfant réinitialise ses services après
chaque message par défaut, tous les N messages avec `--no-reset=N`, jamais avec `--no-reset`. Une application qui
termine un message sur ces événements du *worker*, ou qui compte sur `kernel.reset`, laisse à l'enfant le locataire, la
transaction ou les verrous du message précédent : terminez plutôt l'unité de travail dans un *middleware* du bus, comme
celui-ci quitte le locataire et comme `phil/tenancy-database-bundle` annule les transactions restées ouvertes.

Chaque enfant ouvre ses propres connexions. Un *worker* démarré avec `--concurrency=N` détient jusqu'à N fois les
connexions à la base de données d'un *worker* sans cette option : additionnez les *workers* de chaque hôte par serveur
de base de données, gardez la somme sous la limite de connexions du serveur, à côté de ce que détiennent les serveurs
web, et surveillez les connexions ouvertes par serveur.

Les enfants apprennent comment répartir chaque sorte de message. Les messages sont groupés par bus, transport et classe ;
le premier message d'un groupe s'exécute seul pendant que les autres de son groupe attendent, pour savoir si un
*handler* par lots le prend. Un groupe dont le *handler* travaille par lots est ensuite fixé à un enfant ; tout autre
est réparti sur tous les enfants. Ce qui a été appris vit dans la mémoire du parent : chaque redémarrage — `--time-limit`,
`--memory-limit`, un déploiement, une panne — l'apprend de nouveau, le premier message de chaque groupe seul. Donc :

- **Les classes lentes sur un transport à part.** Un message qui attend derrière le premier message, lent, de son
  groupe, ou derrière un bassin occupé, n'attend rien dont il a besoin.
- **Un second `messenger:consume` pour ce qui est urgent.** Son propre transport, son propre *worker*, sans
  `--concurrency` quand ses *handlers* sont courts : le parent d'un bassin devient le goulot d'étranglement des messages
  courts.
- **`--time-limit` à partir du *handler* le plus lent.** Bien au-dessus, pour qu'un *worker* ne s'arrête pas au milieu
  de son plus long message, et assez long pour que le premier message de chaque groupe, seul après chaque redémarrage,
  soit une petite part du temps.
- **`--memory-limit` pour les fuites.** Il arrête un enfant qui grossit, et le parent le remplace sans réapprendre les
  groupes. Le parent vérifie la même limite sur sa propre mémoire et, au-delà, arrête tout le *worker*, qui réapprend
  chaque groupe à son redémarrage. Ce n'est pas un moyen de borner la durée du *worker*.
- **`--concurrency` seulement pour les *handlers* lents.** Les *handlers* qui attendent le réseau ou un disque y gagnent ;
  les courts n'y gagnent rien. Avec des *handlers* par lots, chaque groupe reste sur un enfant, de sorte que le gain est
  plafonné par le nombre de groupes qui travaillent par lots : plusieurs *workers* conviennent mieux à une seule classe
  par lots.

Depuis Symfony 8.2.0, le parent n'envoie plus de vidage périodique à un enfant qui est dans un *handler* (symfony/symfony
#68459) : un *handler* lent ne retient donc plus le parent et les autres enfants jusqu'à sa fin. Un *worker* qui s'arrête
vide encore chaque enfant, et attend le plus occupé.

Un *handler* par lots qui sert plusieurs locataires reçoit les messages d'un groupe, quel que soit le locataire de chacun,
et son vidage s'exécute dans le locataire du message qui l'a déclenché. Il lit le locataire de chaque message à mesure
que le message lui parvient — `TenantContext::current()` —, le garde à côté du message et traite le lot un locataire à
la fois : chaque groupe de messages dans `TenantContext::within()` pour son locataire, vidé à part, ses messages
accusés ensemble une fois qu'il réussit, ou rejetés chacun avec l'échec quand il échoue. Deux locataires ne sont jamais
écrits dans un même vidage.

## Le mode *worker* de FrankenPHP

Une application servie par FrankenPHP en mode *worker*, qui garde le noyau et le contexte du locataire d'une requête à
l'autre, emploie FrankenPHP 1.14.3 ou plus récent, une version de sécurité. Ses notes énumèrent six failles de
FrankenPHP, trois moyennes et trois basses. Une est dans le mode *worker* : sur un système de fichiers qui ignore la
casse, une requête vers `/Index.php` exécutait le script du *worker* hors du mode *worker*, sans l'`env` de son bloc
`worker`. Deux n'ont pas de correctif dans le code et s'évitent à l'installation : une racine de documents sur un
système de fichiers FAT (GHSA-qvv6-x7vg-cj95), et le répertoire où s'extrait une application embarquée, sur une machine
partagée (GHSA-232x-8crf-5xq4). La version 1.14.2 en a corrigé trois autres dans le mode *worker* : l'identifiant de
session d'une requête dans la constante `SID`, le corps lu par `php://input` ou le code exécuté après le gestionnaire
pouvaient survivre à la requête. Deux failles plus anciennes dépendent de la configuration. Une règle `match` qui envoie
des requêtes à un *worker*, dans une application qui route sur `PATH_INFO`, est exposée à GHSA-hg2f-3j3f-v3r3 : déclarez
le *worker* par son `file`, sans règle `match`. Un `root` de `php_server` bâti d'une valeur du client, comme
`{query.tenant}`, est exposé à GHSA-h69m-723r-5w86 et à GHSA-629j-9g2w-m748 : donnez à `root` un répertoire fixe. Le
locataire est résolu par l'application, jamais par un `root` par locataire. Une troisième, dans `getenv()`, demande le
JIT d'OPcache, coupé par défaut (GHSA-2v8j-j26h-cpx5).

Un *worker* ne réensemence jamais `mt_rand()`, `rand()` ni `shuffle()` entre deux requêtes : une valeur qu'un tiers ne
doit pas deviner se tire avec `random_int()` ou `Random\Randomizer`. Le bundle ne tire aucune de ses valeurs avec ces
fonctions.

## La console

Chaque commande reçoit une option `--tenant` et s'exécute dans ce locataire :

```bash
bin/console app:monthly-report --tenant=retail
```

Une ligne de commande appartient à un opérateur, pas à un compte : le locataire n'est pas vérifié contre les
locataires atteignables. Sans l'option, la commande s'exécute hors de tout locataire. Une commande qui déclare son
propre `--tenant` le garde, et le bundle ne s'en mêle pas. Une référence mal formée arrête la commande avec
`InvalidValue`. `console: false` désactive l'option.

Les liens que fait la commande, comme ceux du gestionnaire d'un message, portent
[l'hôte du locataire](hosts-and-shops.md#les-liens-hors-dune-requête).

## Twig

| Fonction | Retourne |
|---|---|
| `active_tenant()` | La référence du locataire actif, ou `null` |
| `reachable_tenants()` | Les références vers lesquelles le compte peut changer, dans l'ordre du fournisseur |

Les deux sont enregistrées quand `twig/twig` est installé et que `reachable_tenants` est configuré.
