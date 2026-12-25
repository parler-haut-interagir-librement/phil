# Upgrade

[Français](UPGRADE.fr.md)

What an application does when it moves from one minor version of `phil/open-badges-bundle` to the next. The
[changelog](CHANGELOG.md) lists every change.

## From 0.1 to 0.2

A badge the bundle issued verifies as before, and the services, the options and the templates of 0.1 stay.

The URLs of the status lists now name the origin of `issuer.id`, whatever the host of the request. When credentials were
signed on another address of the site, name it:

```yaml
phil_open_badges:
    public_origin: 'https://www.example.org'
```

A document
secured with a Data Integrity proof is refused when a context is written in it, or when it writes a known property or
type under its full IRI. An application that signs or accepts terms of its own names their context by URL, and gives its
document with the `contexts` option:

```yaml
phil_open_badges:
    contexts:
        'https://example.org/contexts/v1': '%kernel.project_dir%/config/jsonld/example-v1.json'
```
