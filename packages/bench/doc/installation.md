# Installation

```sh
composer require --dev phil/bench
```

The package needs PHP 8.5 or later.

It may also live apart from the project, in `vendor-bin` for example: the processes that measure load this package's own
classes and the bootstrap of the project, never the dependencies of `phil-bench`. PHPStan and the editor then need this
package's `src/` to know the attributes.
