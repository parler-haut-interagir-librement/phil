<!-- phil-dev source-sha256=7c61f01241d19725011085fdce3dbf080ac055054548f3048be9ffb525f6fcae -->
# Configuration

Les commentaires de l'exemple restent en anglais, comme dans le code.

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

Une valeur fautive arrête la construction du conteneur en disant ce qui est attendu : une stratégie inconnue, un genre
ou un identifiant de site que la bibliothèque refuse, une source sur une adresse privée, une origine sans adresse de
base.
