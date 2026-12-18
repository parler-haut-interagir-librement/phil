<!-- phil-dev source-sha256=529cf3f78286ef593c37c6667e572a9d5ca0d30f145523cb0138f146cf49c62d -->
# Règles

`ToolCallGuard` vérifie chaque appel avant que l'outil s'exécute, dans cet ordre, et s'arrête au premier refus :

| Vérification | Refusé comme | Ce que l'agent lit |
|---|---|---|
| Le serveur est allumé (`enabled`) | `Disabled` | Le serveur est éteint. |
| Un jeton d'accès a authentifié l'appel, ou la console accorde `local_scopes` | `Unauthenticated` | Appeler un outil demande un jeton d'API. |
| Le jeton détient `access_scope` et la portée de l'outil | `MissingScope` | Le jeton n'accorde pas l'outil. |
| L'outil lit, ou `allow_writes` est ouvert | `WritesDisabled` | Le site ne permet que les outils qui lisent. |
| Le jeton est dans sa limite de débit ; cet appel compte | `RateLimited` | Trop d'appels : attendre. |
| La session ne complète pas la triade létale | `LethalTrifecta` | Ouvrir une nouvelle session pour l'outil. |
| Une personne a approuvé cet appel, si l'outil écrit | `ApprovalRequired`, `ApprovalDenied` | L'approbation qu'il attend, ou qu'il a été refusé. |

Un refus est une erreur d'outil que l'agent lit, `isError` levé, jamais une erreur de protocole : l'agent apprend
pourquoi, et rien de ce que le site détient. Les outils qui écrivent ne sont même pas listés tant que `allow_writes`
est fermé.

Avant tout cela, une requête sur HTTP sans jeton d'accès qui accorde `access_scope` n'atteint jamais le serveur : voir
[Autorisation](authorization.md).

## La triade létale

Un agent qui lit des données privées, lit du texte écrit par quelqu'un du dehors et peut envoyer des données au dehors
peut être poussé par ce texte à envoyer les données ailleurs. Chaque outil déclare ce qu'il expose ; la session du
serveur MCP garde ce que ses appels ont exposé, et l'appel qui compléterait les trois est refusé. La session continue :
les outils qui ne la complètent pas s'exécutent encore.

## Approbations

Le premier appel d'un outil qui écrit est refusé, et demande une approbation liée à cet appel : l'outil, les arguments
tels que l'agent les a donnés, et l'appelant. L'approbation attend `approval_ttl` secondes.

Le propriétaire du jeton — le compte pour lequel il agit — décide sur la page des approbations, connecté au site :

```yaml
# config/routes/phil_mcp.yaml
phil_mcp:
    resource: '@PhilMcpBundle/config/routes.php'
    prefix: /account/agents
```

La page, `/account/agents/approvals` ici, liste les appels des agents du propriétaire avec leurs arguments, échappés,
et approuve ou refuse chacun avec un jeton CSRF. Importez-la derrière le pare-feu où les membres se connectent : une
requête qu'un jeton d'accès a authentifiée est refusée, pour qu'un agent n'approuve jamais ses propres appels. L'appel
d'un autre propriétaire se lit comme inconnu. La page demande Twig, symfony/security-csrf et symfony/routing ; son
gabarit est `page.layout`.

L'opérateur décide de n'importe quel appel dans la console :

```sh
bin/console phil:mcp:approvals
bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e
bin/console phil:mcp:approve 3f9c2a7d0e1b4c5a6d7e --deny
```

La liste montre chaque appel en attente avec ses arguments, échappés. Une fois approuvé, le même appel — même outil,
mêmes arguments dans n'importe quel ordre de clés, même appelant — s'exécute une fois, s'il est fait avant l'échéance de
l'approbation ; le suivant redemande. Un appel refusé l'est tant que dure l'approbation. Une décision n'est jamais
reprise. `Approvals` donne la même chose à une application qui montre les appels en attente sur une page à elle.

Chaque utilisation et chaque décision tient un verrou de symfony/lock, `phil_mcp.approvals`, tiré de `lock_factory` :
deux appels identiques faits au même instant s'exécutent une fois entre eux sur une approbation, l'autre redemande. Le
magasin du verrou doit être partagé par les serveurs web, comme le pool de cache.

## Journaux et piste d'audit

Chaque décision est journalisée sur le canal `mcp` : un appel permis au niveau `info`, un refus au niveau `warning`
avec sa raison et son approbation. L'outil et l'appelant sont nommés — `api_token:` et l'identifiant du jeton,
`oauth:` et le compte, ou `local` —, jamais les arguments, qui peuvent contenir des données privées.

Avec phil/audit-bundle installé, les décisions vont aussi dans sa piste, segment `mcp` : `mcp.call.allowed` et
`mcp.call.refused` avec l'appelant comme acteur et l'outil comme sujet, `mcp.approval.approved` et
`mcp.approval.denied` avec le propriétaire qui a décidé — aucun pour l'opérateur — et l'approbation comme sujet. Un
refus que personne n'a authentifié reste seulement au journal, pour que des requêtes anonymes ne remplissent pas la
piste. Un acteur qui n'est pas un identifiant que la piste indexe, une adresse courriel par exemple, est laissé de côté
plutôt qu'écrit dans une chaîne qui ne peut l'effacer. `audit.enabled: false` tient la piste à l'écart.

## Ce que le bundle ne fait pas

- Émettre des jetons : un serveur d'autorisation le fait, phil/identity-provider-bundle par exemple. Le bundle est le
  serveur de ressources.
- Les ressources et les invites : un module qui en a besoin les déclare à symfony/mcp-bundle par ses attributs, hors
  des règles de ce bundle.
