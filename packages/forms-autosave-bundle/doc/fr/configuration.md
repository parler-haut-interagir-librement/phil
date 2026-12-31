<!-- phil-dev source-sha256=14ebd90b75daa014a94a66647fc99ee01160813727600e64ce6614bc6cdb9ff5 -->
# Configuration

```yaml
# config/packages/phil_forms_autosave.yaml
phil_forms_autosave:
    secret: '%kernel.secret%'   # what keys and owners' hashes are derived with
    previous_secrets: []        # the secrets "secret" replaced, newest first, three at most
    ttl: 604800                 # seconds a draft is kept after its last change, in the browser and on the server
    debounce: 800               # milliseconds the controller waits after the last change before it saves
    max_bytes: 262144           # how large a draft the controller keeps in the browser
    server:
        enabled: false          # whether drafts are also kept on the server, for signed-in users
        store: doctrine         # "doctrine", or "memory" for tests
        connection: default     # the Doctrine connection of the table
        encrypt: true           # sealed through Symfony's KeyManagement component; false stores them in clear
        key: ~                  # the master key of the KMS that seals drafts, required while encrypt is true
        kms: ~                  # a client such as key_management.vault; by default, the component's default client
        max_bytes: 65536        # how large a draft the server keeps
        owner: ~                # a DraftOwner service; by default, the person phil/privacy-bundle knows, or the user of Security
```

| Option | Bornes | Effet |
|---|---|---|
| `secret` | non vide | Le changer donne une nouvelle clé à chaque formulaire : les brouillons conservés sous les anciennes clés ne sont trouvés qu'avec l'ancien secret dans `previous_secrets` |
| `previous_secrets` | 3 au plus, aucun vide | Les brouillons gardés sous eux, dans le navigateur et sur le serveur, sont encore trouvés, puis gardés sous `secret` |
| `ttl` | 60 à 31 536 000 | Les secondes pendant lesquelles un brouillon est gardé après son dernier enregistrement : son échéance est écrite avec lui, dans le navigateur et sur le serveur, puis il est retiré à la lecture, ou purgé |
| `debounce` | 100 à 10 000 | Le contrôleur enregistre quand personne n'a tapé pendant ce délai, et tout de suite quand le formulaire est envoyé ou la page quittée |
| `max_bytes` | 1 024 à 4 194 304 | Un brouillon plus gros n'est pas conservé dans le navigateur : celui d'avant reste, et l'état le dit |
| `server.enabled` | | Active le stockage, ses points de terminaison, sa commande de purge et le mappage de sa table |
| `server.store` | `doctrine`, `memory` | `memory` garde les brouillons dans le processus, vidés entre les requêtes |
| `server.connection` | non vide | La connexion `doctrine.dbal.<name>_connection` |
| `server.encrypt` | | Avec `true`, `symfony/key-management` et une clé maîtresse sont requis ; `false` garde en clair dans la table ce que les utilisateurs ont tapé |
| `server.key` | non vide | La clé maîtresse du KMS qui scelle les brouillons : une clé d'un DSN `sodium://`, un alias, un ARN |
| `server.kms` | non vide | Le service d'un client du composant KeyManagement, comme `key_management.<client>` ; sans lui, le client par défaut |
| `server.max_bytes` | 1 024 à 4 194 304 | Un brouillon plus gros est refusé avec `413` ; un corps plus de deux fois plus gros est lu jusqu'à un octet au-delà du double de la borne, pas plus loin, et pas du tout quand son `Content-Length` le dit |
| `server.owner` | | Un service qui implémente `DraftOwner` ; sans lui, la personne courante de `phil/privacy-bundle` quand il est installé, sinon l'utilisateur de Symfony Security quand SecurityBundle l'est |

Le stockage serveur arrête le conteneur avec un message quand la protection CSRF de FrameworkBundle est désactivée,
quand rien ne nomme l'utilisateur connecté, ou quand le chiffrement est activé sans le composant KeyManagement, sans
`server.key` ou sans le client qui la détient.

## Changer le secret

`secret` vaut `kernel.secret` par défaut : changer ce dernier change la clé de tous les brouillons. Mettez l'ancien
secret dans `previous_secrets` avec le même déploiement :

```yaml
phil_forms_autosave:
    previous_secrets: ['%env(APP_PREVIOUS_SECRET)%']
```

Les brouillons gardés sous l'ancien secret sont trouvés, puis gardés sous le nouveau à leur prochain enregistrement. Une
page ouverte avant le changement enregistre encore son brouillon et envoie son formulaire. Retirez l'ancien secret une
fois `ttl` secondes passées : plus aucun brouillon n'est gardé sous lui.
