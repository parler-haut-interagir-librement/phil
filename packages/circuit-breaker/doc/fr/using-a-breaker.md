<!-- phil-dev source-sha256=d53a4de732abf1b6bf32507732a1a16468a548d83f11f5f42f64bc8ea1d5603e -->
# Utiliser un disjoncteur

## Les appels à un tiers

Interrogez le disjoncteur avant l'appel, envoyez l'appel à sa solution de repli quand il répond `false`, et rapportez le
résultat :

```php
use Phil\CircuitBreaker\CallOutcome;
use Phil\CircuitBreaker\CircuitBreakers;
use Phil\CircuitBreaker\CircuitKey;

final readonly class Geocoder
{
    public function __construct(
        private CircuitBreakers $circuits,
        private GeocodingApi $api,
    ) {
    }

    public function locate(string $address): ?Position
    {
        $breaker = $this->circuits->get(CircuitKey::of('http.geocoding'));

        if (!$breaker->isAvailable()) {
            return null;                      // the fallback: a cached answer, a queue, a message
        }

        $started = hrtime(true);

        try {
            $position = $this->api->locate($address);
        } catch (GeocodingUnavailable) {
            $breaker->record(CallOutcome::failed((int) ((hrtime(true) - $started) / 1_000_000)));

            return null;
        }

        $breaker->record(CallOutcome::succeeded((int) ((hrtime(true) - $started) / 1_000_000)));

        return $position;
    }
}
```

Les résultats qui comptent comme des échecs sont la décision de l'appelant : un délai d'expiration ou une erreur serveur
est un échec du tiers, une réponse qui refuse une requête mal formée ne l'est généralement pas. Il en va de même de la
solution de repli de chaque appel, et de l'alerte que lève un circuit ouvert. La durée, mesurée sur une horloge
monotone comme `hrtime()`, permet à une politique avec un seuil de lenteur de compter les appels lents ;
`recordSuccess()` et `recordFailure()` rapportent un résultat qui n'a pas été mesuré.

## `CircuitBreaker`

| Membre | Effet |
|---|---|
| `key` | La `CircuitKey` publique. |
| `isAvailable(): bool` | `false` quand il est forcé ouvert ou ouvert. Applique d'abord les transitions dues au temps et ne les enregistre que si elles ont changé quelque chose. |
| `state(): CircuitState` | `Open` quand il est forcé ouvert ; sinon, l'état après les transitions dues au temps. |
| `record(CallOutcome $outcome): void` | Inscrit comment s'est passé un appel, sa durée comptée face au seuil de lenteur de la politique, et enregistre le nouvel instantané ; ne fait rien tant qu'il est forcé ouvert. |
| `recordSuccess(): void` | Inscrit un succès et enregistre le nouvel instantané ; ne fait rien tant qu'il est forcé ouvert. |
| `recordFailure(): void` | Inscrit un échec et enregistre le nouvel instantané ; ne fait rien tant qu'il est forcé ouvert. |

Un circuit forcé ouvert par son forçage est indisponible quoi que disent ses compteurs, et n'inscrit rien : ses
compteurs reprennent là où ils étaient quand le forçage est levé.

## Les changements d'un circuit

Avec un répartiteur PSR-14 en dernier argument, un disjoncteur distribue chaque changement de son circuit une fois le
nouvel état enregistré, pour qu'un repli ne tourne jamais des jours sans être vu :

| Événement | Quand | `previous` |
|---|---|---|
| `CircuitOpened` | Les échecs ou les appels lents atteignent leur taux, ou un appel d'essai échoue | `closed` ou `half_open` |
| `CircuitHalfOpened` | La durée d'ouverture est écoulée : des appels d'essai passent | `open` |
| `CircuitClosed` | Assez d'appels d'essai ont réussi | `half_open` |

Chacun est un `CircuitTransition`, avec la `key` du circuit, son nouvel état `state`, son état précédent `previous` et
l'instant `at`, selon l'horloge du disjoncteur. Un écouteur de l'interface entend les trois :

```php
use Phil\CircuitBreaker\Event\CircuitTransition;

$breaker = new CircuitBreaker($key, $policy, $store, $override, $clock, $dispatcher);

$listener = static function (CircuitTransition $transition) use ($logger): void {
    $logger->warning('The circuit {circuit} is {state}.', ['circuit' => $transition->key->value, 'state' => $transition->state->value]);
};
```

Un changement que seul le temps cause, un circuit ouvert qui passe en demi-ouverture, est distribué par l'appel qui
l'enregistre : le premier `isAvailable()`, `state()` ou `record()` après la durée d'ouverture. Un `record()` qui passe le
circuit en demi-ouverture puis l'ouvre ou le ferme de nouveau distribue les deux changements. Chaque processus qui fait
un changement le distribue, si bien que deux processus en course sur un circuit peuvent le faire tous deux. Un forçage
n'enregistre rien, et ne distribue rien.

## `CircuitBreakers`

| Méthode | Retourne |
|---|---|
| `get(CircuitKey $key): CircuitBreaker` | Le disjoncteur ; une clé non déclarée lève `UnknownCircuit`. Un appel à un tiers n'obtient jamais par défaut un circuit non déclaré : sa politique est une décision, écrite avec l'appel. |
| `has(CircuitKey $key): bool` | Si la clé est déclarée. |
| `keys(): list<CircuitKey>` | Les clés déclarées, dans leur ordre. |

Une clé déclarée deux fois lève `InvalidCircuit` à la construction du registre.
