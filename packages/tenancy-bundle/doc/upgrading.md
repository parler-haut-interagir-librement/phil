# Upgrading

## From 0.4 to 0.5

A link made in a worker, with `--tenant` or in `within()` names the host of its tenant, the first one of `hosts`
([hosts-and-shops.md](hosts-and-shops.md#links-outside-a-request)). Set `framework.router.default_uri` for the scheme and
the port, check the first host of a tenant that has several, or name another in `link_hosts`, and restart the workers.
Code that set the host of the router itself can go.

## From 0.4.0 to 0.4.1

Remove from `request.ignored_routes` the routes of `phil/identity-provider-bundle` and `phil/terms-bundle` listed to get
out of an endless redirection between the selector and the second factor or the terms: `ResolveActiveTenant` knows them,
and enters the tenant there when it needs no choice ([integrations.md](integrations.md)).

## From 0.3 to 0.4

0.4 closes paths between tenants in the scoped sessions and the "remember me" cookies
([authentication.md](authentication.md)), and in Doctrine's collections and second-level cache
([doctrine-filter.md](doctrine-filter.md)). Every session opened on a tenant before the upgrade asks for a new login, and
so does every "remember me" cookie of a scoped firewall.

### The providers of the tenants are scoped

The providers that `authentication.tenant_user_providers` names under `tenants` and `default` are scoped to the tenant
their accounts signed in on, without being listed under `user_providers`. Two uses that worked are now refused until the
application declares them:

- an account of `default` that signs in on a host of no tenant, such as the staff on a central host, and goes on to the
  host of a tenant: set `shared_sessions: true`, or give an `AccountSharing`;
- two tenants served by one provider, whose accounts go from one to the other: list both in one group of
  `shared_tenants`.

### One remembered tenant for each firewall

The session keeps the tenant of a login under `_phil_tenancy.signed_in_on.<context>`, the context of the firewall, and
no longer under `_phil_tenancy.signed_in_on` for all of them. Code that read `RememberSignInTenant::SESSION_KEY` reads
`RememberSignInTenant::SESSION_KEY_PREFIX` followed by the context; the value is `false` for a login in no tenant.
`RememberSignInTenant` and `TenantScopedUserProvider` take new arguments, for an application that builds them itself.

Scoping now needs `symfony/security-bundle`: with `symfony/security-http` alone, nothing is registered.

### A change of tenant can be refused

`TenantContext::enter()` and `within()` throw `UnwrittenTenantWork` when a collection of tenant-scoped entities on a
shared entity has changed since the last flush, or when a new entity waits behind the `cascade` of a tenant-scoped one.
Before, the first was written in the next tenant and the second was lost. Flush each tenant's work before leaving it.

```php
$category->products->add($product);
$entityManager->flush();                 // needed since 0.4
$context->within($wholesale, $work);
```

A refused `enter()` leaves the tenant before active, where a failure still leaves none. An activation of the application
that can refuse a tenant implements `GuardedActivation`, and throws from `assertCanActivate()`.

### The second-level cache

A tenant-scoped entity marked `#[ORM\Cache]`, or an association to one, throws `MisconfiguredTenantScope` at its first
use. Remove the attribute, and empty the regions that held these entities.

## From 0.2 to 0.3

### The stamp of a message

`TenantStampMiddleware` now stamps a message with the tenant it is dispatched in, before `dispatch_after_current_bus`;
`TenantMiddleware` no longer does. Both are on every bus by their `#[AsMessageMiddleware]`, and nothing changes for an
application that keeps them there. One that redefined `TenantMiddleware` without autoconfiguration, to list it on some
buses only, does the same for `TenantStampMiddleware` and lists it on the same buses, or their messages leave without a
tenant ([integrations.md](integrations.md#messenger)).

## From 0.1 to 0.2

0.2 closes two paths between tenants in a shared database: Doctrine's identity map, which answered `find()`,
`getReference()` and lazy associations before the filter, and a flush that wrote an entity of another tenant. Nothing
in the configuration changes, but code that switches tenants inside one unit of work behaves differently.

### Flush before switching tenants

A change of tenant — `TenantContext::enter()`, `leave()` or `within()`, or the request, message or command entering
its tenant — detaches the tenant-scoped entities of every entity manager whose filter is enabled. A change made to a
loaded entity is only scheduled at the flush: if the tenant changes first, the entity is detached and its change is
lost, without an error.

```php
// 0.1: the change was written by the flush that came later, under whatever tenant was active.
$order->ship();
$context->within($wholesale, $work);
$entityManager->flush();

// 0.2: flush the tenant's work before leaving it.
$order->ship();
$entityManager->flush();
$context->within($wholesale, $work);
```

An entity scheduled for insertion (`persist()` of a new entity) or deletion (`remove()`) is not detached: its write
waits for the next flush made while its own tenant is active.

### Load entities again after `within()`

An instance loaded before `within()` is no longer managed once the work returns to the tenant before. Read it again
through its repository or `find()`: a change made to the old instance is not tracked.

```php
$order = $entityManager->find(Order::class, 7);
$context->within($wholesale, $work);
$order = $entityManager->find(Order::class, 7);   // managed again, loaded under the tenant before
```

The same holds inside the work: an entity of the outer tenant is not found from the inner one, and an entity loaded
inside the work is detached when it returns.

### `CrossTenantWrite`

`TenantWriteGuard` refuses a flush that would insert, update or delete a tenant-scoped entity of another tenant than
the one set on the filter, and throws `Phil\TenancyBundle\Infrastructure\Exception\CrossTenantWrite`; nothing is
written. It shows code that sets the tenant reference of a new entity from somewhere else than the resolved tenant, or
that flushes a pending insertion after a switch.

- Set the tenant of a new entity from the active tenant, `TenantContext::require()` or `#[CurrentTenant]`.
- Flush each tenant's writes while that tenant is active, as above.
- Work that writes across tenants on purpose — a migration, an import, an administration command — runs without a
  tenant, or with the filter disabled or suspended (see [Design decisions](doctrine-filter.md#design-decisions)); the guard lets it
  write.

A unit of work in no tenant, such as a fixture or a command run without `--tenant`, writes as before.

### Activations of the application

`TenantContext::enter()` now deactivates every activation when one fails, and throws the failure again: the unit of
work is left in no tenant rather than half in the new one. An activation of the application's own must accept
`deactivate()` after an `activate()` that failed, or that was never called.
