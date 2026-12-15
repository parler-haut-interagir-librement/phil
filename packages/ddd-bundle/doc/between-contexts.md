# Between contexts

A context keeps its classes to itself. Of another context, it reaches only what that context chose to share, and the
choice is written in the code with one of two attributes of `Phil\DddBundle\Domain\Attribute`:

| Attribute | On | Means |
|---|---|---|
| `#[SharedContract]` | an interface | Another context may call it: the context publishes the promise and keeps the implementation |
| `#[IntegrationEvent]` | a `final readonly` class | Another context listens to it: a past fact, flat, that often travels asynchronously |

There is no `Contracts` folder: a shared interface stays where its context put it, in `Domain/Repository` or next to
the port it is. The attributes are plain PHP, with no container and no input or output, so the domain may carry them.

## Shared contracts

```php
namespace App\Catalog\Domain;

use Phil\DddBundle\Domain\Attribute\SharedContract;

#[SharedContract]
interface ProductCatalogInterface
{
    public function isListed(string $sku): bool;
}
```

- **An interface only.** The implementation stays the context's own, in its infrastructure, and may change without
  asking another context. The PHPStan rule `philDdd.sharedContractNotInterface` refuses the attribute on a class, an
  enum or a trait.
- **What the signatures name is shared too.** Another context that calls the interface names the types of its
  parameters and of its result: scalars, or classes that carry one of the two attributes. An identifier of the context
  is not shared by the contract: the caller passes its string, as above.

## Integration events

A domain event stays inside its context. An event another context listens to is a class of its own, apart from the
domain events, flat:

```php
namespace App\Catalog\Domain\Event;

use App\Catalog\Domain\EventId;
use App\Catalog\Domain\ProductId;
use DateTimeImmutable;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;

#[IntegrationEvent]
final readonly class ProductPublished
{
    public function __construct(
        public EventId $eventId,
        public DateTimeImmutable $occurredAt,
        public ProductId $productId,
        public string $sku,
    ) {
    }
}
```

The rules of the bundle's PHPStan extension hold its shape:

| Identifier | Refuses |
|---|---|
| `philDdd.integrationEventNotFinalReadonly` | A class that is not `final readonly` |
| `philDdd.integrationEventProperty` | A property that is not an `Identifier`, a scalar or a `DateTimeImmutable`, nullable or not, or an array of them: an object of the domain, an entity, a `DateTime` or a `mixed` array |
| `philDdd.integrationEventId` | No `eventId` property typed with an `Identifier`: the inbox of the listener needs it to handle the event once |
| `philDdd.integrationEventOccurredAt` | No `occurredAt` property typed `DateTimeImmutable` |

**No personal value.** An email, a name or an address is a scalar like any other, and no type tells it apart: the
review keeps it out. The listener asks for what it needs with the identifier, so that a personal value is erased in
one place.

### Loading the PHPStan extension

With `phpstan/extension-installer`, nothing to do: the bundle declares `extension.neon` in its `composer.json`.
Otherwise, include it:

```neon
# phpstan.neon
includes:
    - vendor/phil/ddd-bundle/extension.neon
```

## Deptrac: only the attributes cross

A collector by attribute puts the shared classes of a context in a layer of their own, which the other contexts may
reach; the rest of the context stays in a layer only the context reaches:

```yaml
# deptrac.yaml
deptrac:
    paths: [./src]
    layers:
        - name: Catalog
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Catalog\\.*' }
                must_not:
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\SharedContract' }
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\IntegrationEvent' }
        - name: CatalogShared
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Catalog\\.*' }
                must_not:
                    - { type: layer, value: Catalog }
        - name: Ordering
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Ordering\\.*' }
                must_not:
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\SharedContract' }
                    - { type: attribute, value: 'Phil\DddBundle\Domain\Attribute\IntegrationEvent' }
        - name: OrderingShared
          collectors:
              - type: bool
                must:
                    - { type: classLike, value: '^App\\Ordering\\.*' }
                must_not:
                    - { type: layer, value: Ordering }
    ruleset:
        Catalog: [CatalogShared, OrderingShared]
        CatalogShared: [Catalog]
        Ordering: [OrderingShared, CatalogShared]
        OrderingShared: [Ordering]
```

A shared class reaches its own context — its identifiers, for one —, and nothing of another. An application that
splits each context into its layers (`Domain`, `Application`, `Infrastructure`) applies the same exclusion to each
layer.

## Routing to the outbox

An integration event leaves through the outbox: a Doctrine transport, on the connection of the model, that writes the
message in the transaction of the command. The event is sent if and only if the change is committed, and a worker
delivers it later to the listeners of the other contexts:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            outbox:
                dsn: 'doctrine://default?queue_name=outbox'
                serializer: messenger.transport.symfony_serializer
        routing:
            App\Catalog\Domain\Event\ProductPublished: outbox
```

```bash
bin/console messenger:consume outbox
```

- **Dispatched inside the transaction** of the command bus (`doctrine_transaction`): sent afterwards, an event could
  announce a change that was rolled back, or be lost after a change that was committed.
- **The JSON serializer**, never PHP's native serialization: the flat shape is what lets the event cross the transport
  and be read back by code that does not know the model of its context.
- **Messenger routes by class, parent, interface or namespace (`App\Catalog\Domain\Event\*`), never by attribute.**
  List each integration event, or give them a namespace of their own and route it. Messenger's `#[AsMessage]` would do
  it too, but it is Symfony in the domain, which the domain does not admit.
- **The listener handles each event once**: its inbox records the `eventId` of the events it handled, since a worker may
  deliver an event twice.
