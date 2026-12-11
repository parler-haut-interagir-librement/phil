<!-- phil-dev source-sha256=5a0f3741ee043f65fbdab290099c48978af17ebe4e945f50881fc06c8be3ba22 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Aviser les abonnés d'une série d'une nouvelle entrée | Installez phil/follow-bundle : `NotifySeriesFollowers` publie l'activité ; ou écoutez `EntryAdded` |
| Suivre le statut d'une série | Écoutez `SeriesStatusChanged` |
| Donner un certificat ou un badge pour une série terminée | Écoutez `SeriesFinished` |
| Changer les pages | Remplacez les gabarits ou leurs blocs, comme l'explique [Gabarits](templates.md) |
| Garder les séries ailleurs | Implémentez `SeriesRepositoryInterface` et donnez son alias à votre service |

## Les événements

Les événements sont des événements PSR-14 qui ne portent que des identifiants, envoyés quand un répartiteur
d'événements est enregistré :

| Événement | Porte | Quand |
|---|---|---|
| `EntryAdded` | série, entrée, type et identifiant de la cible | Une entrée a été ajoutée à une série. |
| `SeriesStatusChanged` | série, statut d'avant, statut d'après | Le statut d'une série a changé ; pas quand on lui a donné celui qu'elle avait. |
| `SeriesFinished` | série, membre | Un membre a lu la dernière entrée d'une série qu'il n'avait pas lue, une fois la lecture sauvée. |

```php
use Phil\SeriesBundle\Domain\Event\SeriesFinished;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class CertifyCourse
{
    public function __invoke(SeriesFinished $event): void
    {
        $this->certificates->award($event->member, 'course:'.$event->seriesId);
    }
}
```

## Le magasin

`SeriesRepositoryInterface` garde les séries, leurs saisons et leurs entrées, et les débuts et lectures des membres ;
`DoctrineSeriesRepository` et `InMemorySeriesRepository` passent le même contrat de tests. Un magasin sauve chaque
écriture au retour de sa méthode, ou au retour du `transactional()` le plus extérieur, et reste utilisable après un
refus lancé dans une transaction.
