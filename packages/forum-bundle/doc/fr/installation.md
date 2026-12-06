<!-- phil-dev source-sha256=541f14076d08230e4283c85c6867101817cd6a9f7a1d49a55ff89d6d3154af7a -->
# Installation

```sh
composer require phil/forum-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et Doctrine
ORM 3.8 ou une version plus récente. Il installe `phil/ranking`, `phil/url`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` et `symfony/uid`.

## Paquets facultatifs

Chaque partie est câblée quand la configuration la nomme ou que son paquet est installé, et laissée de côté sinon :

| Paquet | Ce qu'il apporte | Configuration |
|---|---|---|
| `phil/trust-levels` | Les nouveaux comptes sont les membres dont le niveau n'ouvre pas un privilège | `newcomers.trust_levels` |
| `phil/user-blocks` | Un membre qui en bloque un autre ne reçoit aucune réponse de lui | `user_blocks` |
| `phil/moderation-bundle` | Les signalements sur les fils et les réponses vont à sa file d'attente ; ses décisions les masquent, les montrent ou les suppriment | `moderation: true` |
| `symfony/console` | La commande `phil:forum:maintain` | aucune : l'installer suffit |

Un paquet oublié fait échouer la construction du conteneur, avec la ligne `composer require` à exécuter.

## Les tables

Avec le magasin `doctrine` par défaut, le bundle mappe ses entités sur le gestionnaire d'entités que nomme
`entity_manager` (`default`), par attributs, dans cinq tables :

| Table | Ce qu'elle contient |
|---|---|
| `phil_forum_forum` | Les forums : clé, parent, titre, description, étiquettes offertes, mode lent, délai d'archivage |
| `phil_forum_thread` | Les fils : forum, auteur, titre, lien, texte, étiquettes, comptes, clé Hot, états, minuterie, cible de fusion |
| `phil_forum_post` | Les réponses : fil, auteur, texte, message auquel on répond, visibilité, votes |
| `phil_forum_vote` | Une ligne par membre et par fil ou réponse voté |
| `phil_forum_read_mark` | Une ligne par membre et par fil lu |

Générez la migration comme pour les entités de l'application :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

## La maintenance

Les minuteries, l'archivage après inactivité et le rafraîchissement des clés Hot se font quand la maintenance
s'exécute. Lancez-la toutes les quelques minutes, depuis une ligne cron ou un horaire de l'application :

```sh
bin/console phil:forum:maintain
```

Chaque partie traite 500 fils par exécution par défaut, au plus 1 000 avec `--limit` ;
[Utiliser les forums](forums.md#maintenance) décrit chaque partie.
