# Publishing

## The publisher

The bundle calls a `ContentPublisher` of the application, named by the option `publisher`:

```php
namespace App\Editorial;

use App\Repository\ArticleRepository;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\ContentPublisher;

final readonly class ArticlePublisher implements ContentPublisher
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    public function publish(PlannedItem $item): void
    {
        $article = $this->articles->find($item->content->id) ?? throw new \RuntimeException('No such article.');
        $article->publish($item->locale);
    }
}
```

It is called inside the transaction that marks the item published, on the connection of the bundle's entity manager. The
bundle saves the changes: an entity of the same entity manager needs no `flush()`. An exception undoes everything the
transaction did, for every item of the batch. What leaves the database — a file, a message, a request to another site —
is not undone: do it in a listener of `ItemStateChanged`, dispatched once everything is saved. A publisher never clears
the entity manager: the item would then not be marked published, and would go out again at the next run.

With `phil/scheduled-transitions-bundle`, its handlers, `symfony/workflow` included, can publish instead. They are given
the content and the transition `publish`, not the language of the item:

```yaml
phil_editorial_calendar:
    publisher: Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\TransitionHandlerPublisher
```

Without a publisher, `Publish now` only records that a person published the content elsewhere, and nothing goes out alone.

## At the moment

`phil:editorial-calendar:publish` publishes what is due, in the order of the moments, 100 items or batches at a time;
`--limit` changes that number.

- An item goes out alone when it is scheduled, its moment has come, and it is in no batch.
- A batch goes out when its moment has come and **every** item is scheduled. One item that is only ready holds it back,
  and the calendar shows it late.
- Two commands at once never publish the same item twice on MySQL, MariaDB and PostgreSQL, which lock its row. SQLite
  locks no row: run one command at a time there.
- When another change makes the database refuse that lock, as MariaDB does with its error 1020, "Record has changed since
  last read", the item or the batch is read again and the publication goes on, without counting a failure. The publisher
  is called only once the lock is held, never twice for one attempt. Inside a transaction that your code opened, the
  `DeadlockException` of DBAL reaches you: begin your transaction again.

## Failures

A failure is written to the log, counted, and tried again at the next run, `max_attempts` times. The event
`PublicationFailed` says whether it was the last time. The item or the batch then stays scheduled, late in the calendar,
until a person changes it, which starts the count again.

A failure that closes the entity manager ends the run; the next one takes the rest. The command then ends with an error,
as it does for any failure.

## By hand

`Publications::publishItem()` and `publishBatch()` publish now, even before the moment. What is published takes the
moment it went out, an item as a batch, and the calendar shows it there. An item that is only ready may be
published by hand; one of a batch goes out with its batch only.
