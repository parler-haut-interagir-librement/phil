# The changes of the circuits

An open circuit sends its calls to their fallback; a fallback nobody sees can run for days. The bundle makes each
change of a circuit visible three ways.

## Events

The breakers dispatch `CircuitOpened`, `CircuitHalfOpened` and `CircuitClosed` of `phil/circuit-breaker` through the
`event_dispatcher` service, once the new state is stored. Each is a `CircuitTransition`, with the circuit's `key`, its
new `state`, its `previous` state and the instant `at`:

```php
use Phil\CircuitBreaker\Event\CircuitOpened;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class PageOnPaymentsOpened
{
    public function __invoke(CircuitOpened $opened): void
    {
        if ('http.payments' === $opened->key->value) {
            // page whoever is on call
        }
    }
}
```

A change that only time causes, an open circuit turning half-open, is dispatched by the first call that reads the
circuit after its open duration. Each worker that makes a change dispatches it: two workers racing on one circuit may
both do. An override dispatches nothing.

## A line of log

`CircuitTransitionLogger` listens to the three events and writes one line each on the `circuit_breaker` channel: a
warning when a circuit opens, a notice when it turns half-open or closes. The context holds the `circuit`, its `state`
and its `previous` state, never a URL. With Monolog, route the channel where an alert listens:

```yaml
monolog:
    channels: [circuit_breaker]
```

## A health check

With `phil/monitoring-bundle`, `CircuitsHealthCheck` joins the checks under the name `circuits`: up while every circuit
is closed, degraded while one is open or half-open, its summary naming them — `Open: http.payments. Half-open: smtp.`.
Never down: a circuit opens so that the site keeps working without its third party. The thresholds of incidents of
`phil/monitoring-bundle` then alert on a check degraded for too long.

```yaml
phil_circuit_breaker:
    integrations:
        monitoring: auto   # on requires phil/monitoring-bundle, off leaves the check out
```
