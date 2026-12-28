# Configuration

```yaml
phil_content_transfer:
    # "doctrine", or "memory" for tests.
    store: doctrine
    # The Doctrine DBAL connection of the tables.
    connection: default

    import:
        enabled: true
        # The TargetSiteInterface service; the alias of that interface when null.
        target: App\Transfer\TargetSite
        rules:
            # copy, attach, attach-or-copy or skip; the roots are always copied.
            default: copy
            kinds:
                author: attach
                term: attach-or-copy
            # Whether an item received before is kept as it is.
            keep_existing: false
        # Whether a package stays in its table after its import, to be imported again.
        keep_packages: false
        # How long phil:content-transfer:purge leaves a package and its receipt, in days, 1 to 3650.
        retention_days: 90
        http:
            # How long the source site may stay silent, and how long a pull may take, in seconds.
            timeout: 10
            max_duration: 60
            user_agent: 'PhilContentTransfer/0.1'
        sources:
            # A name of 1 to 100 lowercase letters, digits, ".", "_" or "-".
            site-a:
                # The export of the source site: https, a public host, no fragment; http only on localhost, with allow_localhost.
                url: 'https://site-a.example/content-transfer/export'
                # The identifier every package pulled from it must carry.
                origin: site-a.example
                token: '%env(SITE_A_TRANSFER_TOKEN)%'
                # Base addresses and the export on localhost, for development.
                allow_localhost: false

    export:
        enabled: false
        # The SourceSiteInterface service; the alias of that interface when null.
        source: App\Transfer\SourceSite
        origin:
            # This site's identifier, and the base addresses its links are recognized by, 1 to 8.
            id: site-b.example
            bases: ['https://site-b.example']
            allow_localhost: false
        # One token per target site, 32 bytes or more; a shorter one is never accepted.
        tokens: ['%env(SITE_C_TRANSFER_TOKEN)%']
        # The deepest export a target site may ask for, 0 to 10.
        max_depth: 3
        # The budget of the media files in base 64, in bytes: 64 MiB by default and at most.
        max_bytes: 67108864
```

A wrong value stops the build of the container with what is expected: an unknown strategy, a kind or a site identifier
the library refuses, a source on a private address, an origin without base addresses.
