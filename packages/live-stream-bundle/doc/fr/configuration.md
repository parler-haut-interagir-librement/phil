<!-- phil-dev source-sha256=b542aac819efdb0c59694909ca2844d39b678c8c53676cacd29acd4658759880 -->
# Configuration

La configuration du bundle se trouve sous `phil_live_stream` :

```yaml
# config/packages/phil_live_stream.yaml
phil_live_stream:
    enabled: true
    similarity_threshold: 90
    owncast_timeout: 5
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `similarity_threshold` | `90` | Le score, de 50 à 100, à partir duquel deux questions de la scène sont proposées ensemble à la modératrice. |
| `owncast_timeout` | `5` | Les secondes, de 0,5 à 30, à attendre l'état d'un serveur Owncast avant de laisser la diffusion comme elle était. |
