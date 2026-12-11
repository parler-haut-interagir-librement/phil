# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Tell the followers of a series of a new entry | Install phil/follow-bundle: `NotifySeriesFollowers` publishes the activity; or listen to `EntryAdded` |
| Follow the status of a series | Listen to `SeriesStatusChanged` |
| Give a certificate or a badge for a series finished | Listen to `SeriesFinished` |
| Change the pages | Override the templates or their blocks, as [Templates](templates.md) explains |
| Keep the series elsewhere | Implement `SeriesRepositoryInterface` and alias it to your service |

## The events

The events are PSR-14 events that carry identifiers only, dispatched when an event dispatcher is registered:

| Event | Carries | When |
|---|---|---|
| `EntryAdded` | series, entry, target type and identifier | An entry was added to a series. |
| `SeriesStatusChanged` | series, status before, status after | The status of a series changed; not when it was set to the one it had. |
| `SeriesFinished` | series, member | A member read the last entry of a series they had not read, after the reading was saved. |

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

## The store

`SeriesRepositoryInterface` keeps the series, their seasons and entries, and the members' starts and readings;
`DoctrineSeriesRepository` and `InMemorySeriesRepository` pass the same contract of tests. A store saves each write
when its method returns, or when the outermost `transactional()` returns, and stays usable after a refusal thrown in a
transaction.
