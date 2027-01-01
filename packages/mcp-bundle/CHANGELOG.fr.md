<!-- phil-dev source-sha256=d727bd906b9208e8951b45945d8c4d8beca10ac228535756254ad2a3db4d01d7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mcp-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Exige `phil/api-keys-bundle` 0.6, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

## 0.1.3-alpha - 2026-12-29

### Sécurité

- Demande `phil/api-keys-bundle` 0.5, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB, les jetons
  d'`Ann` étaient listés pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.2-alpha - 2026-12-26

### Sécurité

- Le refus de la triade létale ne faisait rien pour un client de la révision 2026-07-28 du protocole, qui n'a pas de
  session : les appels précédents étaient oubliés, et l'outil qui envoie des données s'exécutait après la lecture de
  données privées et de texte extérieur. Sans session, un outil qui envoie des données est maintenant refusé, par
  `Refusal::LethalToken`, à un jeton dont les portées atteignent aussi des données privées et du texte extérieur.
- Les approbations suivent l'identifiant stable auquel appartiennent les jetons d'un compte, que donne le
  `CurrentMember` de `phil/api-keys-bundle`, et non plus l'identifiant de connexion, qui peut passer à quelqu'un
  d'autre.
- Un membre n'approuve plus les appels d'un agent d'une organisation ou d'une application de même identifiant :
  l'opérateur en décide dans la console.
- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- **Rupture** : un jeton qui atteint les trois expositions perd les outils d'envoi quand son client ne garde pas de
  session. Donnez à l'agent un jeton aux portées plus étroites, ou un client qui garde une session ;
  `allow_lethal_trifecta: true` permet encore tout. `Refusal` a un cas de plus, qu'un `match` doit traiter.
- `TokenCallerResolver` prend un `CurrentMember` comme troisième argument, avant la SAPI.
- Exige `phil/api-keys-bundle` 0.4.0-alpha ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.4, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

### Corrigé

- Une approbation attend le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un :
  l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/api-keys-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-18

Il demande symfony/mcp-bundle 1.0 (bêta), sur mcp/sdk 0.9.

### Ajouté

- `SiteTool` et `ToolDefinition` : un module déclare un outil, sa portée, s'il écrit, et ce à quoi il expose l'agent ;
  étiqueté `phil_mcp.tool` par autoconfiguration, listé dans chaque serveur de symfony/mcp-bundle par `SiteToolLoader`.
- `ToolCallGuard`, les règles du site avant chaque appel : éteint par défaut, un jeton d'accès qui détient la portée
  du serveur et celle de l'outil, lecture seule sauf avec `allow_writes`, une limite de débit par
  jeton sur symfony/rate-limiter, et l'appel qui compléterait la triade létale refusé ; chaque décision journalisée sur
  le canal `mcp`, sans les arguments.
- Approbation humaine avant toute écriture d'un agent : le premier appel demande une approbation liée à son outil, à
  ses arguments et à son appelant, et il est refusé ; une fois qu'une personne l'a approuvé, le même appel s'exécute
  une fois. `Approvals`, et les commandes `phil:mcp:approvals` et `phil:mcp:approve` (`--deny`) ; les approbations dans
  un pool de cache PSR-6 jusqu'à leur échéance.
- Chaque utilisation et décision d'une approbation sous un verrou de symfony/lock (`lock_factory`) : deux appels
  identiques faits au même instant s'exécutent une fois entre eux.
- La page où le propriétaire du jeton approuve ou refuse les appels de ses agents, `@PhilMcpBundle/config/routes.php`,
  avec un jeton CSRF ; un jeton d'accès y est refusé, et l'appel d'un autre propriétaire se lit comme inconnu.
- L'autorisation OAuth 2.1 de MCP avec le pare-feu de Symfony : `RequireAccessToken` refuse un point d'accès de
  symfony/mcp-bundle à une requête sans jeton d'accès qui accorde `access_scope` (`require_access_token`), pour que le
  pare-feu réponde 401 avec les métadonnées de ressource protégée du RFC 9728, ou 403 `insufficient_scope` ;
  l'appelant d'un jeton d'accès OAuth est `oauth:` suivi de son compte.
- Les décisions dans la piste de phil/audit-bundle quand il est installé (`audit`), des identifiants seulement.
- Un refus parvient à l'agent comme une erreur d'outil qui dit pourquoi ; les outils qui écrivent ne sont pas listés
  tant que les écritures sont fermées.
- Un serveur sur STDIO depuis la console n'appelle que ce que `local_scopes` lui accorde, rien par défaut.
- La configuration `phil_mcp` et sa recette Flex.
- Le squelette du paquet, la documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.
