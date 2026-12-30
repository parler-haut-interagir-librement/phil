# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/ddd-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change. [phil/rector](https://github.com/parler-haut-interagir-librement/rector)
rewrites the PHP code of the application; what it leaves to do by hand is in its documentation.

## From 0.6 to 0.7

### The domains of the contexts are mapped

With DoctrineBundle, every `src/<Context>/Domain/` becomes a mapping by attributes, named after the context:

- Remove from `doctrine.yaml` the mappings of the contexts that follow this layout. One that stays, under the name of the
  context, replaces the one of the bundle: nothing changes for it.
- An application whose `src/` is not `App` sets `context_mappings.namespace`.
- An entity of a domain that was mapped nowhere now is: run `bin/console doctrine:schema:validate`. To leave a context
  out, map it to `false`; to leave them all out, set `context_mappings: false`.

See [Context mappings](doc/configuration.md#context-mappings).

## From 0.5 to 0.6

### The assets and templates of the contexts are found

Nothing changes for an application whose contexts have no `Infrastructure/assets/` and no `Infrastructure/templates/`.
Otherwise, these folders become AssetMapper, Stimulus and Twig paths, under the name of the context, in
snake_case for the assets (`@Ordering/show.html.twig`, `asset('ordering/images/logo.svg')`):

- A path the application already declares, written as the same absolute path, keeps the namespace the application gives
  it. Remove it to use the one of the bundle, or switch the bundle's off with `context_assets: false` or
  `context_templates: false`.
- The files of `assets/` become public.
- Move the Stimulus controllers of a context from `assets/controllers/` to `assets/controllers/<context>/`: directly in
  `controllers/`, their identifier does not carry the context.

See [Context assets and templates](doc/configuration.md#context-assets-and-templates).

## From 0.4 to 0.5

### The core comes from phil/ddd

The types without Symfony moved to `phil/ddd`, which the bundle requires, with no alias. An application replaces its
`use` statements:

| 0.4 | 0.5 |
|---|---|
| `Phil\DddBundle\Domain\Identifier\Identifier` | `Phil\Ddd\Identifier\Identifier` |
| `Phil\DddBundle\Domain\Exception\DomainError` | `Phil\Ddd\Exception\DomainError` |
| `Phil\DddBundle\Domain\Exception\InvalidValue` | `Phil\Ddd\Exception\InvalidValue` |
| `Phil\DddBundle\Domain\Event\DomainEvent` | `Phil\Ddd\Event\DomainEvent` |
| `Phil\DddBundle\Domain\Attribute\IntegrationEvent` | `Phil\Ddd\Attribute\IntegrationEvent` |
| `Phil\DddBundle\Domain\Attribute\SharedContract` | `Phil\Ddd\Attribute\SharedContract` |
| `Phil\DddBundle\Application\Bus\Command`, `Query`, `CommandBus`, `QueryBus` | `Phil\Ddd\Bus\Command`, `Query`, `CommandBus`, `QueryBus` |

The prefixes are enough for a search and replace across `src/` and `tests/`:

```bash
grep -rl 'Phil\\DddBundle\\Domain\\' src tests | xargs sed -i '' 's/Phil\\DddBundle\\Domain\\/Phil\\Ddd\\/g'
grep -rlE 'Phil\\DddBundle\\Application\\Bus\\(Command|Query)' src tests \
    | xargs sed -i '' -E 's/Phil\\DddBundle\\Application\\Bus\\(Command|CommandBus|Query|QueryBus)\b/Phil\\Ddd\\Bus\\\1/g'
```

A `phpstan.neon` that includes `vendor/phil/ddd-bundle/extension.neon` includes `vendor/phil/ddd/extension.neon`
instead; with `phpstan/extension-installer`, nothing changes. The identifiers of the error rules, `philDdd.*`, keep their
names. A Deptrac configuration that lets the domain of a context reach the bundle lets it reach `Phil\Ddd\` instead (see
[Maker commands](doc/maker.md)).

### Attributes replace the handler interfaces

`CommandHandler` and `QueryHandler` are gone, with no transition: a class that still implements one is no longer
tagged, and a command sent to it finds no handler. Each handler carries the attribute instead:

```php
// 0.4
use Phil\DddBundle\Application\Bus\CommandHandler;

final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}

// 0.5
use Phil\DddBundle\Application\Attribute\AsCommandHandler;

#[AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}
```

`#[AsQueryHandler]` replaces `QueryHandler` the same way. The bus is still the one the configuration names. A handler
that carried `#[AsMessageHandler]` next to the interface, for its options, moves them to the new attribute
(`handles`, `method`, `priority`, `fromTransport`) and drops `#[AsMessageHandler]`: the container build now refuses a
class that carries both. `bin/console debug:messenger` lists each handler under its bus, as before.
