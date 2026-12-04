<!-- phil-dev source-sha256=ed9306d1fec4c6d27208f4ad356bdc2d78345f490969e7e81efaa68c668b0fb4 -->
# Objectifs et comptes

Un objectif est un compteur et ses paliers. Le service `Phil\MilestonesBundle\Application\Milestones` change le
compteur et les déblocages, et dit où en est un objectif :

```php
use Phil\MilestonesBundle\Application\Milestones;

final readonly class PledgeController
{
    public function __construct(private Milestones $milestones)
    {
    }

    public function show(): array
    {
        $progress = $this->milestones->progress('pledges');

        return [
            'raised' => $progress->value,
            'next' => $progress->next()?->id,
            'remaining' => $progress->remaining(),
        ];
    }
}
```

`progress()` donne le `Progress` de `phil/milestones` : les paliers atteints, débloqués, en attente d'approbation et
visibles, le prochain palier publié, ce qui reste pour l'atteindre, le pourcentage vers lui et les récompenses encore
valides.

## Compter depuis les événements de l'application

Branchez une classe d'événement à un objectif dans la [configuration](configuration.md), et chaque événement de cette
classe compte : de son `by`, ou de ce que l'événement dit quand il implémente `CountsTowardGoalsInterface` :

```php
use Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface;

final readonly class OrderRefunded implements CountsTowardGoalsInterface
{
    public function __construct(public string $orderId, public int $cents)
    {
    }

    public function countTowardGoal(string $goalId): int
    {
        return -$this->cents;
    }
}
```

Un compte de 0 ne compte rien. Seule la classe exacte branchée compte : une sous-classe se branche à part.

## Compter depuis un worker

Quand Messenger est installé, le bundle traite `CountTowardGoal`, qui ne porte que l'identifiant de l'objectif et le
compte. Routez-le vers un transport asynchrone pour compter hors de la requête :

```php
$bus->dispatch(new CountTowardGoal('pledges', 2_500));
```

Un message réessayé après un échec peut compter deux fois. Quand le compteur doit égaler exactement les données de
l'application, recomptez-les et appelez `set()` : régler deux fois la même valeur ne change rien.

## Changer un objectif

| Méthode | Fait |
|---|---|
| `add($goalId, $by)` | Ajoute au compteur, ou retire sous 0, et débloque les paliers automatiques atteints. |
| `set($goalId, $value)` | Règle le compteur, comme une valeur saisie à la main ou recomptée. |
| `refresh($goalId)`, `refreshAll()` | Débloque les paliers automatiques atteints sans compte : les jours venus, un seuil abaissé. |
| `unlock($goalId, $milestoneId)` | Débloque un palier par l'administration, atteint ou non ; vérifier ce droit revient à l'application. |
| `revoke($goalId, $milestoneId)` | Retire un déblocage ; un palier automatique encore atteint se débloque de nouveau au prochain changement. |
| `close($goalId)` | Ferme l'objectif : aucun de ses paliers ne se débloque plus, et les récompenses `until_close` prennent fin. |

Le compteur reste de 0 à 1 000 000 000 000 000 : un compte qui sortirait de ces bornes est refusé par
`CounterRefused`, et l'objectif garde son compteur. Un compteur qui baisse ne rebloque rien. Un objectif fermé compte
encore, mais ne débloque rien. Un objectif qui compte des jours refuse `add()` et `set()` : son compteur est le jour de
l'objectif, lu à l'horloge dans le fuseau horaire de son début, 1 le premier jour.

Un objectif inconnu lève `UnknownGoal` ; un palier inconnu, ou un déblocage d'un objectif fermé, lève `InvalidUnlock`
de `phil/milestones`.

## Le verrou

Chaque changement tourne dans une transaction qui met d'abord à jour la rangée de l'objectif : la base retient tout
autre changement du même objectif jusqu'à ce qu'elle valide. Le changement lit le compteur et les déblocages, décide,
puis écrit ; deux comptes simultanés comptent donc tous deux, et un palier se débloque une fois. Le premier changement
d'un objectif insère sa rangée ; quand une autre requête l'a insérée d'abord, seule l'insertion est annulée et le
changement attend le verrou de cette requête. Un changement fait dans la transaction de l'application
est validé ou annulé avec elle.

Le bundle écrit par la connexion : compter ne vide jamais les entités de l'application. Des déblocages abîmés ne sont
jamais lus comme moins nombreux, ce qui annoncerait des paliers de nouveau : leur lecture lève `InvalidUnlock`.

## Les événements

Une fois un changement enregistré, le bundle envoie sur le répartiteur d'événements, chaque événement ne portant que
des identifiants et des dates :

| Événement | Quand |
|---|---|
| `Phil\Milestones\MilestoneUnlocked` | Un palier débloqué, par le compteur ou par l'administration (`byAdministration`). |
| `Phil\MilestonesBundle\Domain\Event\MilestoneRevoked` | Un déblocage retiré. |
| `Phil\MilestonesBundle\Domain\Event\GoalClosed` | Un objectif fermé. |

Un écouteur peut annoncer le palier, accorder sa récompense ou envoyer un message à lui.
