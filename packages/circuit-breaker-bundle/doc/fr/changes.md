<!-- phil-dev source-sha256=13576fbfa604e1c69c60522200ee5d7983103b35fdfc34f392a70061fa67e530 -->
# Les changements des circuits

Un circuit ouvert envoie ses appels à leur repli ; un repli que personne ne voit peut tourner des jours. Le bundle rend
chaque changement d'un circuit visible de trois façons.

## Événements

Les disjoncteurs distribuent `CircuitOpened`, `CircuitHalfOpened` et `CircuitClosed` de `phil/circuit-breaker` par le
service `event_dispatcher`, une fois le nouvel état enregistré. Chacun est un `CircuitTransition`, avec la `key` du
circuit, son nouvel état `state`, son état précédent `previous` et l'instant `at` :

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

Un changement que seul le temps cause, un circuit ouvert qui passe en demi-ouverture, est distribué par le premier
appel qui lit le circuit après sa durée d'ouverture. Chaque processus qui fait un changement le distribue : deux
processus en course sur un circuit peuvent le faire tous deux. Un forçage ne distribue rien.

## Une ligne de journal

`CircuitTransitionLogger` écoute les trois événements et écrit une ligne chacun sur le canal `circuit_breaker` : un
avertissement quand un circuit s'ouvre, une notice quand il passe en demi-ouverture ou se ferme. Le contexte porte le
`circuit`, son état `state` et son état précédent `previous`, jamais une URL. Avec Monolog, dirigez le canal là où une
alerte écoute :

```yaml
monolog:
    channels: [circuit_breaker]
```

## Un contrôle de santé

Avec `phil/monitoring-bundle`, `CircuitsHealthCheck` rejoint les contrôles sous le nom `circuits` : en service tant que
chaque circuit est fermé, dégradé tant qu'un circuit est ouvert ou à demi ouvert, son résumé les nommant —
`Open: http.payments. Half-open: smtp.`. Jamais en panne : un circuit s'ouvre pour que le site continue sans son tiers.
Les seuils d'incident de `phil/monitoring-bundle` signalent alors un contrôle dégradé trop longtemps.

```yaml
phil_circuit_breaker:
    integrations:
        monitoring: auto   # on requires phil/monitoring-bundle, off leaves the check out
```
