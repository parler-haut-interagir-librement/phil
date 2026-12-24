# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the exchanges elsewhere | Implement `Domain\Contract\ExchangeRepository` and alias it to your service; it keeps the sealed values as it receives them, and records a draw, a giver's question number or an answer only where none is yet. |
| Change the draw's search | Replace the service `phil_secret_santa.drawer` with a `Phil\SecretSanta\Drawer` built with other bounds. |
| Read the time from elsewhere | Replace the service `phil_secret_santa.clock` with another PSR-20 clock. |
