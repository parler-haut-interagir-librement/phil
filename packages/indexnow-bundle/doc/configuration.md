# Configuration

The bundle's configuration lives under `phil_indexnow`:

```yaml
# config/packages/phil_indexnow.yaml
phil_indexnow:
    enabled: true
    sites:
        - { host: example.org, key: '%env(INDEXNOW_KEY)%' }
        - host: docs.example.org
          key: '%env(INDEXNOW_DOCS_KEY)%'
          key_location: 'https://docs.example.org/guide/%env(INDEXNOW_DOCS_KEY)%.txt'
    endpoint: 'https://api.indexnow.org/indexnow'
    timeout: 10
    http_client: http_client
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `sites` | none | The hosts whose pages are submitted. Without a site, no address is ever queued. The list of an environment, under `when@staging` for instance, replaces the whole list instead of adding to it. |
| `sites[].host` | required | The host name, in lowercase: a site served on two hosts is two sites. |
| `sites[].key` | required | Its key, 8 to 128 letters, digits or hyphens, from the secrets. |
| `sites[].key_location` | `null` | The address of the key file when it is not `/{key}.txt` on the host; named after the key, without a query. It then vouches only for the addresses of the same scheme and port under its folder. |
| `endpoint` | `https://api.indexnow.org/indexnow` | The IndexNow endpoint, an `https` address; each engine shares what it receives with the others. |
| `timeout` | `10` | The most seconds a submission waits for the endpoint. |
| `http_client` | `http_client` | The service of the HTTP client that submits, such as a scoped client of FrameworkBundle. |

A host, a key or a location refused is reported when the `IndexNow` service is first built, since the keys are read
from the secrets at run time: publishing or retiring a page, or asking for a key file, then throws `InvalidIndexNow`.
While no page is published, the commands, the messages and the other pages go on without the key.
