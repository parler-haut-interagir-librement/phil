<!-- phil-dev source-sha256=a77dc1281dc7c0838d2f415da207ac4455af0f642cb67875c39736923fb109de -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/cors-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-26

### Ajouté

- La configuration `phil_cors` : `enabled`, et `paths`, des expressions régulières sur le chemin dans l'ordre où elles
  sont lues, chacune avec sa politique — `allow_origins`, `allow_origin_patterns`, `allow_methods` (`GET`, `HEAD`,
  `POST` par défaut), `allow_headers`, `expose_headers`, `allow_credentials`, `max_age` et `allow_private_network`.
- Des vérifications pendant la compilation du conteneur, ou à la construction des services pour une valeur lue de
  l'environnement : un joker avec des identifiants, `*` à côté d'autres valeurs ou parmi les méthodes, l'origine
  `null`, une origine avec un chemin, un port par défaut ou un port supérieur à 65535, un motif d'origine non ancré par
  `^` et `$`, un motif qui ne compile pas, une méthode ou un en-tête qui n'est pas un jeton HTTP, un chemin sans origine
  ou sans méthode, et un `max_age` hors de 0 à 86400.
- `CorsPolicy`, construite et vérifiée dans le code ou à partir de la configuration : les origines exactes dans une
  table de hachage, des motifs ancrés, les méthodes et les en-têtes comparés sans tenir compte de la casse, un `Origin`
  de plus de 512 octets jamais permis.
- `PathRule` et `PathPolicyResolver`, la première règle qui correspond au *path info* ; `PolicyResolver`, l'interface
  à laquelle une application donne un alias pour choisir les politiques à sa façon.
- `CorsHeaders` : la réponse à une requête préliminaire, `204` avec les en-têtes `Access-Control-Allow-*` seulement
  quand l'origine, la méthode et chaque en-tête demandé sont permis, les en-têtes demandés renvoyés quand tout en-tête
  est permis, et `Access-Control-Allow-Private-Network` quand il est demandé et permis ;
  `Access-Control-Request-Headers` borné à 4096 octets et 64 noms ; sur les autres réponses, `Vary: Origin` toujours,
  les `Access-Control-Allow-Origin`, `Access-Control-Allow-Credentials` et `Access-Control-Expose-Headers` de
  l'application retirés, puis posés pour une origine permise.
- `CorsListener` : les requêtes préliminaires des chemins configurés reçoivent leur réponse sur `kernel.request` à la
  priorité 250, avant le routeur et le pare-feu ; les réponses de ces chemins décorées sur `kernel.response`, pages
  d'erreur comprises ; les sous-requêtes laissées telles quelles ; aucun état entre les requêtes.
- La recette Flex, dans `recipe/0.1` : le bundle enregistré et une règle pour `^/api/` dont les origines correspondent
  à `CORS_ALLOW_ORIGIN`.
- La documentation dans `doc/` : l'installation, la configuration, la façon dont les requêtes reçoivent leur réponse,
  la migration depuis NelmioCorsBundle, les points d'extension, les tests et la référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
