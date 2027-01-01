<!-- phil-dev source-sha256=77eef235e1899d53a0fa5284c5e8b0f7cd5680e19f9e39006f10d345e272656e -->
# Battements de cœur

## Déclarer les tâches

```yaml
phil_monitoring:
    heartbeats:
        tasks:
            backup: { every: 86400, grace: 3600 }   # once a day, an hour of grace
            invoices: { every: 300 }                # every five minutes
```

Une tâche doit émettre un battement toutes les `every` secondes. Elle est en retard dès que son dernier battement date
de plus que `every` et `grace` additionnés. Une tâche qui n'a émis aucun battement depuis que les battements sont
conservés est `never`, et ne déclenche pas d'alerte, pour qu'un déploiement ne signale pas toutes les tâches d'un coup.
Seule une tâche déclarée émet un battement : le stockage garde une entrée par tâche de la configuration.

## Émettre un battement

Depuis Symfony Scheduler, donnez au message l'interface `HeartbeatTask` :

```php
use Phil\MonitoringBundle\Application\Contract\HeartbeatTask;

final readonly class BackUpDatabase implements HeartbeatTask
{
    public function heartbeatTask(): string
    {
        return 'backup';
    }
}
```

La tâche émet son battement une fois que le *handler* du message a terminé : une exécution qui lance une exception
n'en émet pas. Un message qui nomme une tâche non déclarée est journalisé comme avertissement.

Depuis une tâche cron, émettez le battement une fois le travail réussi :

```sh
0 3 * * * cd /srv/app && ./backup.sh && bin/console phil:monitoring:heartbeat backup
```

La commande échoue pour une tâche non déclarée. Depuis le code de l'application, `Heartbeats::beat()` indique si la
tâche est déclarée.

Chaque battement est daté par l'horloge du serveur qui exécute la tâche : gardez les serveurs à l'heure, avec NTP. Un
battement en avance de 60 secondes au plus est gardé devant un plus ancien ; au-delà, il rend la vérification
`heartbeats` dégradée, et le battement suivant le remplace, avec un avertissement au journal.

## L'interrupteur d'homme mort

Une ronde de l'interrupteur signale, une seule fois, chaque tâche en retard depuis sa dernière alerte : la tâche est
marquée et reste silencieuse jusqu'à son prochain battement. Lancez une ronde chaque minute, depuis un seul planning ou
une seule tâche cron :

```php
use Phil\MonitoringBundle\Application\Message\WatchHeartbeats;
use Symfony\Component\Scheduler\RecurringMessage;

$schedule->add(RecurringMessage::every('1 minute', new WatchHeartbeats()));
```

```sh
* * * * * cd /srv/app && bin/console phil:monitoring:watch
```

La commande affiche chaque tâche et échoue tant que l'une est en retard, pour un cron qui envoie ses échecs par
courriel.

## Une seule alerte pour plusieurs workers

Chaque ronde signale une tâche sous un verrou de Symfony Lock nommé `phil_monitoring.heartbeat.<task>`. Le verrou est
pris sans attente et tenu au plus `heartbeats.lock.ttl` secondes, 30 par défaut. Une ronde qui trouve le verrou pris
saute la tâche. La ronde qui le tient relit la marque d'alerte avant de notifier. Ainsi, deux *workers* ou deux
serveurs ne signalent jamais deux fois le même retard, même quand un second planning tourne par erreur.

```yaml
framework:
    lock: '%env(LOCK_DSN)%'        # a store every server shares: Redis, Valkey, a database…

phil_monitoring:
    heartbeats:
        lock:
            factory: lock.factory  # the application's LockFactory
            ttl: 30
```

La garantie vaut entre serveurs seulement si le stockage de la fabrique de verrous est partagé : le stockage `flock`
par défaut de FrameworkBundle couvre les *workers* d'un seul serveur. Un stockage de verrous en échec est journalisé au
niveau erreur, et la tâche attend la ronde suivante. Un verrou qui ne peut pas être libéré est journalisé comme
avertissement et expire de lui-même.

### Durée de vie du verrou

Le bail du verrou expire après `heartbeats.lock.ttl` secondes, pour qu'une ronde qui meurt n'empêche pas la tâche d'être
signalée. Une ronde le renouvelle, et vérifie qu'il est toujours le sien, après avoir relu la marque d'alerte — une
ronde dont le verrou a expiré entre-temps laisse la tâche à la ronde qui le détient maintenant —, puis après chaque
envoi.

Un envoi qui a dépassé le verrou est journalisé comme avertissement, « The alert of the scheduled task {task} outlasted
its lock: another round may have sent it too. », et n'est pas refait. La ronde continue alors avec les autres canaux
seulement si elle peut reprendre le verrou ; quand une autre ronde le détient, c'est elle qui envoie le reste.

Gardez `ttl` au-dessus de l'envoi le plus long du notificateur, et non de leur somme : le délai d'expiration de son
transport quand il envoie sur-le-champ — un transport de clavardage HTTP attend jusqu'au délai d'expiration du client
HTTP, 60 secondes par défaut, au-dessus du `ttl` par défaut de 30 —, ou quelques secondes quand le notificateur envoie
par Messenger et que la ronde ne fait que répartir un message. Un avertissement dans le journal signifie qu'un envoi a
duré plus longtemps que `ttl` : augmentez `ttl`, réduisez le délai d'expiration du transport, ou envoyez par Messenger.

## Les alertes

Chaque alerte est une `Notification` de Symfony Notifier, sur les canaux et avec l'importance de `heartbeats.alerts` :

> Scheduled task "backup" is late
>
> It was expected to run again by 2026-11-09T04:00:00+00:00.

Elle va aux destinataires administrateurs — `framework.notifier.admin_recipients` —, et une seule fois à la destination
par défaut du canal pour un canal de clavardage, quel que soit le nombre de destinataires. Elle nomme seulement la tâche
et le moment où elle était attendue. Sans Notifier, les tâches en retard sont marquées et rendues à la commande, qui les
affiche.

Chaque canal reçoit son propre envoi, et chaque destinataire son propre courriel ou texto ; un destinataire sans adresse
courriel, ou sans numéro de téléphone, est laissé hors de ce canal. Ce qui ne peut pas être envoyé est journalisé au
niveau erreur et réessayé à la ronde suivante, sans que les autres reçoivent l'alerte deux fois. Nommez pour cela les
canaux dans `heartbeats.alerts.channels` : sans eux, la politique de canaux de Notifier choisit, et l'alerte est un seul
envoi, réessayé en entier.

Le canal « email » demande un expéditeur, `framework.mailer.envelope.sender` ou un en-tête `From`, et, dès que
`symfony/twig-bridge` est installé, `twig/cssinliner-extra` et `twig/inky-extra` : sans eux, chaque alerte échoue et
n'est que journalisée. Mettez une tâche en retard une fois, et vérifiez que le courriel arrive, avant de compter dessus.

Les destinataires administrateurs viennent du service de l'alias `AdminRecipientsProviderInterface`, que Notifier fait
pointer sur `notifier`. Une application qui décore `notifier` par une classe qui n'implémente pas l'interface laisse les
alertes sans destinataire administrateur : les canaux « email » et « sms » n'atteignent alors personne, et chacune de ces
alertes est journalisée comme avertissement, `The alert of the scheduled task {task} has no admin recipient: its email
or sms channel reached no one.`, la tâche étant marquée quand même. Le décorateur implémente
`AdminRecipientsProviderInterface`, ou l'application fait pointer l'alias sur un service qui l'implémente :

```yaml
services:
    Symfony\Component\Notifier\AdminRecipientsProviderInterface: '@app.admin_recipients'
```

Les tâches en retard rendent aussi la vérification `heartbeats` dégradée, pour qu'un moniteur qui lit la vue détaillée
les voie.
