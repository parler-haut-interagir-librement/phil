<!-- phil-dev source-sha256=0a41a875ebda7ba01ed0e03cf1b5a84e98519ebf8463d77ca8a71b63c3315364 -->
# Importations sur un worker

Une grande archive ou un grand PDF est lu en mémoire et ses images sont stockées une par une : importer un livre est une
tâche pour un *worker* de Messenger plutôt que pour une requête. Lorsque `async` est activé, `DocumentImportQueue` prend
le fichier dans la requête et le *worker* l'importe.

```yaml
# config/packages/phil_document_import.yaml
phil_document_import:
    async:
        transport: async                                  # ImportDocument routed to this transport
        directory: '%kernel.project_dir%/var/document-imports'
```

```php
use Phil\DocumentImport\Exception\DocumentImportException;
use Phil\DocumentImportBundle\Application\DocumentImportQueue;

#[Route('/manuscripts/import', methods: ['POST'])]
public function import(Request $request, DocumentImportQueue $queue): Response
{
    $file = $request->files->get('manuscript');

    try {
        $claim = $queue->submit((string) file_get_contents($file->getPathname()), filename: $file->getClientOriginalName());
    } catch (DocumentImportException $exception) {
        return $this->render('manuscripts/refused.html.twig', ['reason' => $exception->getMessage()], new Response(status: 422));
    }

    $manuscript->awaitImport($claim);

    return $this->redirectToRoute('manuscript_show', ['id' => $manuscript->id()]);
}
```

## Le chemin d'un fichier

1. `submit()` refuse sur-le-champ ce que `DocumentImports` refuserait sans lire le fichier : des octets plus grands que
   `limits.total_bytes`, un format qui n'est pas dans `formats.import`, un format qu'il ne peut pas détecter. Il lève
   `LimitExceeded` ou `UnsupportedFormat`.
2. Le fichier, son nom et son format vont à `PendingImports`, qui rend une référence.
3. `ImportDocument` est réparti avec la référence et rien d'autre : aucun octet du fichier, aucun nom de fichier, rien
   sur la personne qui l'a envoyé. Un transport, ses journaux et sa file des échecs ne voient qu'un identifiant.
4. Sur le *worker*, `ImportDocumentHandler` reprend le fichier par sa référence et l'importe avec `DocumentImports` :
   d'abord l'analyse préalable — l'antivirus, lorsque `phil/upload-scan-bundle` est enregistré —, puis le lecteur.
5. Un document importé répartit `DocumentImported` avec la référence dans `$claim`. Un fichier que la bibliothèque
   refuse — qui n'est pas ce que dit son format, plus grand que les limites une fois décodé, refusé par l'antivirus —
   répartit `DocumentImportFailed` avec la référence et l'exception dans `$reason`. Dans les deux cas, la référence est
   libérée.
6. Toute autre erreur — le magasin de médias est injoignable, un écouteur échoue — laisse la référence en place, et
   Messenger essaie de nouveau le message.

Une référence déjà libérée, par un message traité deux fois, est laissée telle quelle.

```php
use Phil\DocumentImportBundle\Domain\Event\DocumentImported;
use Phil\DocumentImportBundle\Domain\Event\DocumentImportFailed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ManuscriptImports
{
    #[AsEventListener]
    public function imported(DocumentImported $event): void
    {
        if (null === $event->claim) {
            return; // an import of the request, not of the worker
        }

        $manuscript = $this->manuscripts->awaitingImport($event->claim);
        $manuscript->replaceText(new Ujo()->encode($event->imported->document), $event->imported->report->toArray());
    }

    #[AsEventListener]
    public function failed(DocumentImportFailed $event): void
    {
        $this->manuscripts->awaitingImport($event->claim)->importRefused($event->reason->getMessage());
    }
}
```

## Où attendent les fichiers

Le magasin par défaut, `FilesystemPendingImports`, écrit chaque fichier dans `async.directory` : ses octets dans
`<claim>.document`, son nom et son format dans `<claim>.json`, lisibles seulement par leur propriétaire, dans un
répertoire qu'il crée avec les mêmes permissions. Une référence est 32 chiffres hexadécimaux aléatoires ; toute autre
référence ne désigne aucun fichier, si bien qu'une référence lue dans un message n'atteint jamais l'extérieur du
répertoire. Choisissez un répertoire que le serveur web ne sert pas et que le *worker* peut lire : sur plusieurs machines,
un volume partagé, ou un magasin propre à l'application.

Le répertoire ne doit être ouvert qu'à son propriétaire, en mode 0700 : celui qui accorde une permission à son groupe ou
aux autres comptes est refusé par une `RuntimeException` avant qu'un octet soit écrit. Chaque fichier est créé en mode
0600 sous un nom temporaire, écrit, puis renommé : aucun autre compte ne peut l'ouvrir pendant son écriture, et un
fichier qui ne peut être écrit ne laisse rien derrière lui. Le nom et le format sont encodés avant l'écriture des
octets, si bien qu'un nom qui n'est pas en UTF-8 est refusé par une `JsonException` et ne laisse aucun fichier non plus.

Un magasin propre à l'application implémente `Phil\DocumentImportBundle\Application\Contract\PendingImports` — `keep()`,
`take()`, `release()` — et est nommé dans `async.store` : un stockage d'objets, une table de base de données. Ses
références sont de 1 à 255 lettres, chiffres, `.`, `_` ou `-`, la forme qu'accepte `ImportDocument`.

Un fichier dont le message est perdu reste dans le magasin : une tâche planifiée de l'application supprime les fichiers
plus vieux que la plus longue importation qu'elle attend.

## Acheminement

`async.transport` achemine `ImportDocument` vers un transport de Messenger, avant l'acheminement propre à l'application,
qui l'emporte lorsqu'il nomme aussi le message. Sans lui, l'application achemine le message, ou Messenger le traite aussitôt
dans la requête.

## Exécuter le *worker*

Une importation peut durer des secondes ou des minutes. Acheminez `ImportDocument` vers un transport à part, et
consommez-le avec des *workers* à part, pour qu'une longue importation ne retarde jamais les messages qu'un utilisateur
attend, comme un courriel :

```yaml
# config/packages/phil_document_import.yaml
phil_document_import:
    async:
        transport: document_import
```

```sh
php bin/console messenger:consume document_import --time-limit=3600
```

Un *worker* vérifie `--time-limit` entre les messages et n'arrête jamais une importation en cours : fixez-le plus long
que l'importation la plus lente, pour qu'un *worker* ne redémarre pas après presque chaque message, et donnez au
gestionnaire de processus un délai d'arrêt plus long que cette importation.

Pour importer plus de documents à la fois, lancez plusieurs *workers* sur le transport, ou un seul *worker* avec
`messenger:consume --concurrency=N`. Les importations sont les gestionnaires qui conviennent à `--concurrency` : elles
attendent l'antivirus, le disque et la médiathèque. Depuis Symfony 8.2.0
([symfony/symfony#68459](https://github.com/symfony/symfony/pull/68459)), le processus parent ne vide plus un enfant
qui est dans un gestionnaire : une longue importation ne retient donc plus le parent et les autres enfants jusqu'à sa
fin ; seul un *worker* qui s'arrête vide chaque enfant, et attend celui qui importe.

`--concurrency=N` fait du *worker* un parent qui récupère les messages et confie chacun à l'un d'au plus N processus
enfants, dont chacun démarre l'application entière et ouvre ses propres connexions : comptez jusqu'à N fois les
connexions à la base de données d'un seul *worker*. Le parent regroupe les messages par bus, transport et classe, et
exécute seul le premier message de chaque groupe, pour savoir si son gestionnaire travaille par lots ;
`ImportDocumentHandler` ne le fait pas, de sorte que ses messages sont ensuite répartis sur tous les enfants. Ce qui a
été appris vit dans la mémoire du parent, et chaque redémarrage l'apprend de nouveau, la première importation seule.
Donc :

- **Les importations sur un transport à part.** Un message qui attend derrière la première importation après un
  redémarrage, ou derrière un bassin occupé, n'attend rien dont il a besoin.
- **Un second `messenger:consume` pour ce qui est urgent.** Son propre transport, son propre *worker*, sans
  `--concurrency` quand ses gestionnaires sont courts : le parent d'un bassin devient le goulot d'étranglement des
  messages courts.
- **`--time-limit` à partir de l'importation la plus lente**, comme plus haut : la première importation après chaque
  redémarrage, seule, reste alors une petite part du temps.
- **`--memory-limit` pour les fuites.** Un enfant qui le dépasse est arrêté et remplacé sans réapprendre les groupes ;
  le parent vérifie la même limite sur sa propre mémoire et, au-delà, arrête tout le *worker*, qui réapprend chaque
  groupe quand le gestionnaire de processus le relance.

## Le mode *worker* de FrankenPHP

Une application qui reçoit les fichiers dans des requêtes servies par FrankenPHP en mode *worker*, qui garde le noyau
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
