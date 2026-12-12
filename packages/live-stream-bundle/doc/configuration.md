# Configuration

The bundle's configuration lives under `phil_live_stream`:

```yaml
# config/packages/phil_live_stream.yaml
phil_live_stream:
    enabled: true
    similarity_threshold: 90
    owncast_timeout: 5
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `similarity_threshold` | `90` | The score, 50 to 100, from which two questions of the stage are proposed to the moderator together. |
| `owncast_timeout` | `5` | Seconds, 0.5 to 30, to wait for an Owncast server's status before leaving the stream as it was. |
