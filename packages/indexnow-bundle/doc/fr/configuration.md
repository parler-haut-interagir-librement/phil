<!-- phil-dev source-sha256=a4b9914e96d6974cf697166e3db24757bf127d3184f55cacc4f5468551a7eade -->

# Configuration

La configuration du bundle vit sous `phil_indexnow` :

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

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `sites` | aucun | Les hôtes dont les pages sont envoyées. Sans site, aucune adresse n'est jamais mise en file. La liste d'un environnement, sous `when@staging` par exemple, remplace toute la liste au lieu de s'y ajouter. |
| `sites[].host` | requis | Le nom d'hôte, en minuscules : un site servi sur deux hôtes est deux sites. |
| `sites[].key` | requis | Sa clé, de 8 à 128 lettres, chiffres ou traits d'union, tirée des secrets. |
| `sites[].key_location` | `null` | L'adresse du fichier de clé quand ce n'est pas `/{key}.txt` sur l'hôte ; nommé d'après la clé, sans requête. Il ne répond alors que des adresses de même schéma et de même port sous son dossier. |
| `endpoint` | `https://api.indexnow.org/indexnow` | Le point d'accès IndexNow, une adresse `https` ; chaque moteur partage ce qu'il reçoit avec les autres. |
| `timeout` | `10` | Le plus de secondes qu'un envoi attend le point d'accès. |
| `http_client` | `http_client` | Le service du client HTTP qui envoie, comme un client restreint de FrameworkBundle. |

Un hôte, une clé ou un emplacement refusé est signalé à la première construction du service `IndexNow`, puisque les
clés sont lues dans les secrets à l'exécution : publier ou retirer une page, ou demander un fichier de clé, lève alors
`InvalidIndexNow`. Tant qu'aucune page n'est publiée, les commandes, les messages et les autres pages se passent de la
clé.
