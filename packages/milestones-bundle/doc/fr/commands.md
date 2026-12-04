<!-- phil-dev source-sha256=bcf8dc6089931a71864d58a467afb1a525c198905c1a733de823b1b1af36d00a -->
# Commandes console

| Commande | Fait |
|---|---|
| `phil:milestones:show <goal>` | Affiche le compteur de l'objectif et chaque palier avec son état : débloqué avec sa date en UTC, en attente d'approbation, ou bloqué. Les paliers cachés sont listés aussi. |
| `phil:milestones:set <goal> <value>` | Règle le compteur à un nombre entier, 0 ou plus, et débloque les paliers automatiques qu'il atteint. |
| `phil:milestones:unlock <goal> <milestone>` | Débloque un palier par l'administration ; `--revoke` retire le déblocage. |
| `phil:milestones:close <goal>` | Ferme l'objectif. |
| `phil:milestones:advance [goal]` | Débloque les paliers que les objectifs atteignent sans compte, pour un objectif ou tous. |

Chaque commande échoue, avec sa raison, sur un objectif ou un palier inconnu et sur une valeur que l'objectif refuse.

Un objectif qui compte des jours débloque ses paliers quand il est rafraîchi. Lancez `phil:milestones:advance` depuis
une tâche cron, ou depuis le Scheduler de l'application :

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('milestones')]
final class MilestonesSchedule implements ScheduleProviderInterface
{
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(RecurringMessage::every('1 hour', new RunCommandMessage('phil:milestones:advance')));
    }
}
```
