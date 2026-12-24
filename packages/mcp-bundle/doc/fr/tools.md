<!-- phil-dev source-sha256=750606f0f147f09a6879dc39031b9070e68ba89caabccf6d4ab5aa9926312ff3 -->
# Outils

Un module offre un outil aux agents par un service qui implémente `Phil\McpBundle\Application\Contract\SiteTool`.
L'autoconfiguration lui donne l'étiquette `phil_mcp.tool` ; le bundle le liste dans chaque serveur MCP.

```php
use Phil\McpBundle\Application\Contract\SiteTool;
use Phil\McpBundle\Domain\Exposure;
use Phil\McpBundle\Domain\ToolAccess;
use Phil\McpBundle\Domain\ToolDefinition;

final readonly class ListEvents implements SiteTool
{
    public function __construct(private EventCatalogue $events)
    {
    }

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(
            name: 'events.list',
            description: 'Lists the public events of the site, the next ones first.',
            scope: 'events:read',
            access: ToolAccess::Read,
            exposures: [],
            inputSchema: ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'maximum' => 50]]],
            title: 'Events',
        );
    }

    public function call(array $arguments): mixed
    {
        return $this->events->next($arguments['limit'] ?? 10);
    }
}
```

## La définition

| Partie | Ce qu'elle dit |
|---|---|
| `name` | Le nom que l'agent appelle : 1 à 128 lettres ASCII, chiffres, `_`, `-` et `.`, unique parmi les outils. |
| `description` | Ce que l'agent lit pour choisir l'outil ; obligatoire. |
| `scope` | La portée de phil/api-keys-bundle qu'un jeton doit détenir pour l'appeler, en plus de celle du serveur. |
| `access` | `Read` par défaut ; `Write` pour un outil qui modifie le site. |
| `exposures` | Ce à quoi l'outil expose l'agent : `PrivateData`, `OutsideText`, `Exfiltration`. |
| `inputSchema` | Le JSON Schema des arguments, un objet ; le SDK vérifie chaque appel par rapport à lui. |
| `title` | Un titre pour les personnes qui lisent la liste. |

Une définition invalide lève `InvalidToolDefinition` à la construction du catalogue, comme deux outils d'un même nom.

## Écrire

Un outil `ToolAccess::Write` est laissé hors de la liste tant que `allow_writes` est fermé. Même alors, son appel ne
s'exécute qu'une fois qu'une personne a approuvé cet appel précis : voir [Règles](rules.md#approbations). L'agent le
voit comme un outil destructeur.

## Ce qu'un outil expose

Déclarez chaque exposition de l'outil, quel que soit son accès :

| Exposition | Quand |
|---|---|
| `PrivateData` | L'outil rend ce qui n'est pas public : données des membres, brouillons, commandes, messages. |
| `OutsideText` | L'outil rend du texte que le site ne contrôle pas : commentaires, messages, pages lues ailleurs. |
| `Exfiltration` | L'outil peut envoyer des données hors du site : un courriel, une requête vers une adresse que l'agent donne, une publication. |

Le bundle refuse l'appel qui donnerait les trois à une même session, et n'appelle donc jamais un outil qui a les
trois, sauf si `allow_lethal_trifecta` est ouvert. Sans session, il se fie aux portées du jeton : voir
[Règles](rules.md#la-triade-létale). Donnez aux outils qui envoient des données une portée à eux.

## Le résultat

`call()` reçoit les arguments que le schéma a acceptés, sans ceux du SDK, et rend ce que l'agent reçoit : une chaîne,
ou une valeur que MCP écrit en JSON. Une exception autre que celles du SDK devient une erreur interne, dont l'agent ne
voit pas le message.
