<!-- phil-dev source-sha256=292b9212c2eaabbbfbdc8feb8f57c68b05f57c128228bdbd5edef076c18f12e4 -->
# Messenger

```php
$bus->dispatch(new WriteEpub('story', '42', 'stories/42.epub'));
```

`WriteEpub` transporte le nom d'une source de livres, un identifiant et le chemin sous lequel conserver le livre : aucun
texte, aucun renseignement personnel, rien de lourd. Le worker reconstruit le livre à partir des enregistrements de
l'application avec la source, l'écrit et le conserve. Il répartit ensuite `EpubStored` (la source, l'identifiant, le
chemin et l'endroit où le stockage le conserve) lorsqu'un répartiteur d'événements se trouve dans le conteneur.

| Échec | Ce que fait Messenger |
|---|---|
| `StorageFailed`, le `WriteFailed` de la bibliothèque | Fait une nouvelle tentative : un disque plein ou un stockage inaccessible peut être passager (`RecoverableMessageHandlingException`) |
| Toute autre exception de `phil/epub` ou du bundle : une source inconnue, un livre que la bibliothèque refuse, une police qui ne peut pas être incorporée | Ne fait pas de nouvelle tentative (`UnrecoverableMessageHandlingException`) |

Acheminez le message vers un transport asynchrone comme n'importe quel autre :

```yaml
framework:
    messenger:
        routing:
            Phil\EpubBundle\Application\Message\WriteEpub: async
```

## Exécuter le *worker*

Construire un long livre prend du temps. Donnez à `WriteEpub` un transport à part quand d'autres messages partagent le
*worker*, pour qu'un livre ne retarde jamais les messages qu'un utilisateur attend, comme un courriel :

```yaml
framework:
    messenger:
        transports:
            epub: '%env(EPUB_TRANSPORT_DSN)%'
        routing:
            Phil\EpubBundle\Application\Message\WriteEpub: epub
```

```sh
php bin/console messenger:consume epub --time-limit=3600
```

Un *worker* vérifie `--time-limit` entre les messages et n'arrête jamais un livre en cours : fixez-le plus long que le
livre le plus lent, pour qu'un *worker* ne redémarre pas après presque chaque message.

Pour écrire plus de livres à la fois, lancez plusieurs *workers* sur le transport, ou un seul *worker* avec
`messenger:consume --concurrency=N`. Les livres sont les gestionnaires qui conviennent à `--concurrency` : chacun prend
des secondes ou des minutes, en bonne partie à lire des enregistrements et des fichiers. Depuis Symfony 8.2.0
([symfony/symfony#68459](https://github.com/symfony/symfony/pull/68459)), le processus parent ne vide plus un enfant
qui est dans un gestionnaire : un long livre ne retient donc plus le parent et les autres enfants jusqu'à sa fin ; seul
un *worker* qui s'arrête vide chaque enfant, et attend celui qui écrit.

`--concurrency=N` fait du *worker* un parent qui récupère les messages et confie chacun à l'un d'au plus N processus
enfants, dont chacun démarre l'application entière et ouvre ses propres connexions : comptez jusqu'à N fois les
connexions à la base de données d'un seul *worker*. Le parent regroupe les messages par bus, transport et classe, et
exécute seul le premier message de chaque groupe, pour savoir si son gestionnaire travaille par lots ; `EpubHandler` ne
le fait pas, de sorte que les messages `WriteEpub` sont ensuite répartis sur tous les enfants. Ce qui a été appris vit
dans la mémoire du parent, et chaque redémarrage l'apprend de nouveau, le premier livre seul. Donc :

- **Les livres sur un transport à part.** Un message qui attend derrière le premier livre après un redémarrage, ou
  derrière un bassin occupé, n'attend rien dont il a besoin.
- **Un second `messenger:consume` pour ce qui est urgent.** Son propre transport, son propre *worker*, sans
  `--concurrency` quand ses gestionnaires sont courts : le parent d'un bassin devient le goulot d'étranglement des
  messages courts.
- **`--time-limit` à partir du livre le plus lent**, comme plus haut : le premier livre après chaque redémarrage, seul,
  reste alors une petite part du temps.
- **`--memory-limit` pour les fuites.** Un enfant qui le dépasse est arrêté et remplacé sans réapprendre les groupes ;
  le parent vérifie la même limite sur sa propre mémoire et, au-delà, arrête tout le *worker*, qui réapprend chaque
  groupe quand le gestionnaire de processus le relance.

## Le mode *worker* de FrankenPHP

Une application qui demande des livres dans des requêtes servies par FrankenPHP en mode *worker*, qui garde le noyau
d'une requête à l'autre, emploie FrankenPHP 1.14.3 ou plus récent, une version de sécurité. Ses notes énumèrent six
failles de FrankenPHP, trois moyennes et trois basses. Une est dans le mode *worker* : sur un système de fichiers qui
ignore la casse, une requête vers `/Index.php` exécutait le script du *worker* hors du mode *worker*, sans l'`env` de
son bloc `worker`. Deux n'ont pas de correctif dans le code et s'évitent à l'installation : une racine de documents sur
un système de fichiers FAT (GHSA-qvv6-x7vg-cj95), et le répertoire où s'extrait une application embarquée, sur une
machine partagée (GHSA-232x-8crf-5xq4). La version 1.14.2 en a corrigé trois autres dans le mode *worker* :
l'identifiant de session d'une requête dans la constante `SID`, le corps lu par `php://input` ou le code exécuté après
le gestionnaire pouvaient survivre à la requête. Deux failles plus anciennes dépendent de la configuration. Une règle
`match` qui envoie des requêtes à un *worker*, dans une application qui route sur `PATH_INFO`, est exposée à
GHSA-hg2f-3j3f-v3r3 : déclarez le *worker* par son `file`, sans règle `match`. Un `root` de `php_server` bâti d'une
valeur du client, comme `{query.tenant}`, est exposé à GHSA-h69m-723r-5w86 et à GHSA-629j-9g2w-m748 : donnez à `root` un
répertoire fixe. Une troisième, dans `getenv()`, demande le JIT d'OPcache, coupé par défaut (GHSA-2v8j-j26h-cpx5).

Un *worker* ne réensemence jamais `mt_rand()`, `rand()` ni `shuffle()` entre deux requêtes : une valeur qu'un tiers ne
doit pas deviner se tire avec `random_int()` ou `Random\Randomizer`. Le bundle ne tire aucune de ses valeurs avec ces
fonctions.
