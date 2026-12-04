<!-- phil-dev source-sha256=51b0d9ad5ec339dcf60c3153c618359f129024438cff2645287027625956941f -->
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
