<!-- phil-dev source-sha256=5385d7d0b3b00352c4944838f6b5f4c891ce5b80221e88aa65f0a5c3c5787d5a -->
# Files d'attente Messenger

## La page

Importez `config/routes/queues.php` derrière le pare-feu de l'application. La page montre :

- chaque transport que Messenger connaît, avec le nombre de ses messages — `not counted` pour un transport qui ne sait
  pas compter —, les transports d'échec étant marqués, et depuis combien de temps ses messages dus attendent quand il est
  sous `queue_wait` ;
- pour chaque transport d'échec, ses premiers messages en échec, jusqu'à `queues.failed_limit` : l'identifiant, la
  classe du message, la classe de la dernière erreur, le transport sur lequel il a échoué, ses nouvelles tentatives
  sur ce transport, et le moment de son dernier échec.

Le nombre est celui que donne le transport. Le transport Doctrine compte les messages qu'il remettrait maintenant : ni
ceux envoyés avec un délai qui n'est pas passé, ni ceux qu'un *worker* traite.

Un transport illisible est montré `unavailable`, son erreur étant journalisée ; les autres sont montrés. Chacun est lu à
son tour : gardez des délais de connexion courts.

Ni le contenu d'un message ni le texte de son erreur ne sont lus : l'un comme l'autre peut contenir des renseignements
personnels. Utilisez `bin/console messenger:failed:show <id>` pour examiner un message, là où s'appliquent les accès de
la console.

## L'attente

Un nombre laisse passer un seul message qui attend depuis une heure. Pour un transport Doctrine sous `queue_wait`, la
page montre aussi, parmi les messages dus — ceux qu'aucun *worker* ne détient et dont l'`available_at` est passé —, deux
durées :

- l'**âge** du plus ancien, depuis son envoi : `oldest sent 18 min 5 s ago` ;
- le **retard** du plus en retard, depuis son `available_at` : `most overdue late by 4 min`.

Un message envoyé avec un `DelayStamp` pour 18 h n'est pas dû avant : il attend sans être en retard, et compte à partir
de 18 h. Son âge compte le délai que son expéditeur a demandé, son retard non : le retard signale des *workers* qui
prennent du retard. Un transport sans message dû affiche `no message due` ; un transport hors de `queue_wait`,
`not measured`.

Un message pris par un *worker* n'est pas dû pendant son traitement. Quand le *worker* s'arrête avant la fin, le message
reste dans la table, et Messenger le livre de nouveau une fois écoulé le `redeliver_timeout` du transport : il est alors
dû de nouveau, en retard depuis la fin de ce délai, son âge toujours compté depuis son envoi.

```yaml
phil_monitoring:
    queue_wait:
        async: { max_delay: 600, max_age: 3600 }
        mails: { connection: queues, table: messenger_messages, queue_name: mails, redeliver_timeout: 7200 }
```

`connection`, `table`, `queue_name` et `redeliver_timeout` sont ceux du DSN ou des options du transport, `default`,
`messenger_messages`, `default` et 3600 secondes s'ils ne sont pas fixés. Recopiez un `redeliver_timeout` changé sur le
transport : avec un délai plus court ici, un message encore en traitement compterait comme dû.

Chaque transport enregistre la vérification `messenger_wait.<transport>`, dégradée au-delà de l'un ou l'autre de deux
seuils, en secondes, et en bonne santé quelle que soit l'attente sans eux :

- `max_delay`, quand le message le plus en retard l'est de plus : les *workers* sont arrêtés ou prennent du retard ;
- `max_age`, quand le plus ancien message dû a été envoyé il y a plus longtemps. Contrairement au retard, l'âge ne
  repart pas de zéro quand un message laissé par son *worker* est dû de nouveau. Il compte le délai d'un `DelayStamp` :
  fixez `max_age` au-dessus du plus long envoyé au transport.

Les dates de la table sont écrites en UTC, et lues en UTC quel que soit le fuseau horaire de PHP ou de l'horloge ; une
date hors du format de la plateforme lance `InvalidValue`, pour que la vérification soit en panne plutôt qu'en bonne
santé avec des messages cachés.

Messenger ne donne aucune date pour les messages d'un récepteur : pour un autre transport — Redis, AMQP —, implémentez
`QueueWaitReader` et enregistrez une `QueueWaitCheck` avec lui ; la page ne mesure que les transports de `queue_wait`.

## Ses actions

Chaque message en échec a deux formulaires, envoyés avec un jeton CSRF d'identifiant `phil_monitoring_queues` :

- **Relancer** répartit de nouveau le message, vers le transport sur lequel il a échoué, et le retire du transport
  d'échec ;
- **Retirer** le retire du transport d'échec.

Les deux redirigent vers la page avec `303 See Other`. Un transport qui n'est pas un transport d'échec, ou un message
absent, répond `404` ; un jeton absent ou erroné, `400`. Avec des jetons CSRF sans état, ajoutez l'identifiant à
`framework.csrf_protection.stateless_token_ids`.

Depuis la console, `bin/console messenger:failed:remove <id>` retire un message. Pour garder les échecs un temps limité,
lancez la commande ci-dessous depuis un planificateur, pour chaque transport d'échec avec `--transport`. Ce qui est
retiré ne peut plus être relancé, et un message sans date d'échec connue n'est jamais choisi.

```sh
bin/console messenger:failed:remove --failed-before='-30 days' --force
```

## Qui la voit

La page et ses actions demandent `queues.role`, `ROLE_ADMIN` par défaut, au vérificateur d'autorisation. Un
utilisateur qui ne l'a pas reçoit la réponse du pare-feu à une page refusée : une page de connexion pour un visiteur
anonyme, `403` pour un utilisateur connecté.

La page n'est servie que si l'application a un bus Messenger, Twig, le routeur, le vérificateur d'autorisation et le
gestionnaire de jetons CSRF. S'il en manque un, `MonitoringPass` retire son contrôleur, et ses routes, si elles sont
importées, n'en trouvent aucun. `queues.enabled: false` retire complètement la page et les files d'attente.

## Sa mise en page

Hors d'une interface d'administration EasyAdmin, la page étend `queues.layout`, qui définit les blocs `title` et
`content`. La mise en page du bundle est une page simple qui demande aux robots de ne pas l'indexer ; donnez la mise en
page de l'administration de l'application pour y placer la page, avec sa navigation et ses styles. Sur un tableau de
bord EasyAdmin, `queues.layout` ne sert pas : voir plus bas.

La page reçoit aussi `routes`, le nom de route de chaque action par `index`, `retry` et `remove` : celui du bundle, ou
celui du tableau de bord. Une page que l'application remplace dans `templates/bundles/PhilMonitoringBundle/` envoie ses
formulaires par elle, pour qu'ils restent sur le tableau de bord dans une interface d'administration.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philmonitoring/monitoring.css`, que `bin/console assets:install` publie et qu'AssetMapper
sert aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même
feuille : ses règles s'appliquent dans un élément de la classe `phil-monitoring`.

## Sa langue

Les textes de la page et le libellé de son lien de menu sont dans le domaine `phil_monitoring`, en anglais et en
français ; le traducteur les donne dans la langue de la requête. Une application les traduit dans une autre langue par
un catalogue `translations/phil_monitoring.<langue>.php` qui lui est propre, ou en change un en redéfinissant sa clé.
Sans le composant de traduction, la page affiche les clés.

## Dans une interface d'administration EasyAdmin

Quand EasyAdminBundle (5.11.2 ou plus récent) est enregistré, le bundle greffe la même page sur chaque tableau de bord
par `#[AdminRoute]`, avec le même rôle, le même jeton, les mêmes réponses et les mêmes formulaires. EasyAdmin nomme ses
routes d'après celle du tableau de bord :

| Route sous le tableau de bord `admin` | Chemin sous celui du tableau de bord | Même action que |
|---|---|---|
| `admin_queues_index` | `/queues` | `phil_monitoring_queues` |
| `admin_queues_retry` | `/queues/{transport}/{id}/retry` | `phil_monitoring_queues_retry` |
| `admin_queues_remove` | `/queues/{transport}/{id}/remove` | `phil_monitoring_queues_remove` |

Sur ces routes, la page est rendue dans `@PhilMonitoring/easyadmin/layout.html.twig`, avec le menu et le thème du
tableau de bord : le `title` de la page devient le titre de la page et son `content` le bloc `main` d'EasyAdmin ; la
page garde son propre titre, et l'en-tête de contenu d'EasyAdmin est donc omis. Ses formulaires et la redirection après
une action restent sur les routes du même tableau de bord. Importer `config/routes/queues.php` devient alors
facultatif : sans EasyAdmin, ou pour une page hors de l'interface d'administration, les routes du bundle fonctionnent
comme avant.

Le menu du tableau de bord pointe vers la page :

```php
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;

public function configureMenuItems(): iterable
{
    yield MonitoringAdmin::menuItem();
}
```

`MonitoringAdmin::menuItem()` donne un `MenuItem::linkTo()` sur l'action `index` du contrôleur, avec le libellé
`menu.queues` du domaine `phil_monitoring` et l'icône `fa fa-layer-group`, sauf si d'autres sont donnés. Couvrez le chemin du tableau de bord
par le pare-feu, comme pour toute page de l'interface d'administration ; la page et ses actions vérifient toujours
`queues.role`.
