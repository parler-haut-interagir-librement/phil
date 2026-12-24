<!-- phil-dev source-sha256=35777f7f744fc6cf237835ff264ae250ccefa3c6330d79cad57b93d1256cef18 -->
# phil/mcp-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/mcp-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/mcp-bundle)

**Le serveur MCP d'un site sur symfony/mcp-bundle : outils des modules, éteint par défaut, portées des clés d'API,
limites de débit, écritures approuvées par une personne, triade létale refusée.**

phil/mcp-bundle est un bundle Symfony qui laisse des agents d'IA appeler les outils que déclarent les modules d'un site,
par le Model Context Protocol, au travers des serveurs de symfony/mcp-bundle et du SDK PHP officiel. Il n'apporte aucun
protocole à lui, seulement les règles du site, vérifiées avant chaque appel :

- le serveur est éteint tant que le site ne l'allume pas ;
- le serveur est un serveur de ressources OAuth 2.1, comme MCP le décrit : une requête sans jeton d'accès qui accorde
  sa portée ne l'atteint jamais ;
- un appel demande un jeton d'accès — de phil/api-keys-bundle, ou OAuth — qui détient la portée du serveur et celle de
  l'outil ;
- chaque jeton a sa limite de débit ;
- lecture seule d'abord : les outils qui modifient le site ne sont même pas listés tant que le site ne les permet pas,
  et chaque appel de l'un d'eux attend alors que le propriétaire du jeton l'approuve sur une page du site, puis
  s'exécute une fois, un verrou empêchant deux appels identiques d'utiliser tous deux une approbation ;
- une session qui réunirait des données privées, du texte venu de l'extérieur du site et un moyen d'envoyer des données
  au dehors — la « triade létale » — se voit refuser l'appel qui la compléterait, et sans session un
  jeton qui atteint les trois ne peut rien envoyer ;
- chaque décision est journalisée avec l'outil et l'appelant, jamais avec les arguments, et gardée dans la piste de
  phil/audit-bundle quand il est installé.

Un refus parvient à l'agent comme une erreur d'outil qu'il peut lire, qui dit pourquoi.

## État

| Partie | État |
|---|---|
| `ToolDefinition`, `SiteTool` et le catalogue des outils | Implémenté et testé |
| `ToolCallGuard` : éteint par défaut, portées, lecture seule, limite de débit, triade létale, journal | Implémenté et testé |
| `Approvals` : l'approbation par une personne de chaque appel qui écrit, sous un verrou de symfony/lock | Implémenté et testé |
| La page où le propriétaire du jeton approuve, et les commandes de l'opérateur | Implémenté et testé |
| L'autorisation OAuth 2.1 de MCP : `RequireAccessToken`, appelants OAuth, avec le pare-feu de Symfony | Implémenté et testé |
| Le journal dans phil/audit-bundle | Implémenté et testé |
| `SiteToolLoader`, les outils dans chaque serveur de symfony/mcp-bundle | Implémenté et testé |
| Configuration et recette Flex | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, le bundle, le serveur MCP, les jetons d'API, la page. |
| [Autorisation](doc/fr/authorization.md) | OAuth 2.1 de MCP : les métadonnées de ressource protégée, PKCE, l'audience, le pare-feu. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Outils](doc/fr/tools.md) | Déclarer un outil : sa définition, sa portée, ce qu'il écrit, ce qu'il expose. |
| [Règles](doc/fr/rules.md) | Les vérifications de chaque appel, dans leur ordre, les approbations et leur page, les journaux et la piste. |
| [Points d'extension](doc/fr/extension-points.md) | Les services qu'une application remplace, et l'étiquette des outils. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/mcp-bundle
```

```yaml
# config/packages/mcp.yaml: symfony/mcp-bundle, one server over HTTP
mcp:
    servers:
        site:
            registry: '*'

# config/packages/phil_mcp.yaml
phil_mcp:
    enabled: true
```

Un service qui implémente `SiteTool` est alors offert aux agents dont le jeton d'accès détient la portée `mcp` et la
portée de l'outil.

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 avec symfony/lock, symfony/mcp-bundle 1.0 (bêta) avec mcp/sdk 0.9,
phil/api-keys-bundle 0.2.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous Le Gnome Archiviste ; un projet Parler Haut Interagir Librement. Voir [LICENSE](LICENSE).
