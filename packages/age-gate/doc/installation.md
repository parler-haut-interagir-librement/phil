# Installation

```sh
composer require phil/age-gate
```

The package needs PHP 8.5 or later. `AgeDeclarations` takes a PSR-20 clock, such as `symfony/clock`, and a store of
your own for the visit, such as one over the session.
