# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the configuration and the wiring,
schemas and their sources, the JSON files on a temporary directory, the staff audience, values read back after a
definition changed, the form type on a form factory of its own, the Twig functions and the lint command.

The functional suite, under `tests/Functional`, runs the bundle in an application of FrameworkBundle and TwigBundle in
French, with the schema `course` in JSON files: the form rendered with its theme, sections as fieldsets, the values
template, the violations worded in French, the schemas forgotten by the kernel's reset, and the lint command.

The benchmark, `tests/Benchmark/ShownValuesBench.php`, reads back the values a member sees of a hundred fields — a fifth
internal, twenty formulas —, as a record's page does, and the same after the definition refused one value:

```sh
composer bench
```

In the monorepo, Infection holds the package at 100 % of covered mutants.
