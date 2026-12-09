<!-- phil-dev source-sha256=19b72d3e8b23b8ab81ef202a3510e28a2eef2005673ea0038035ddc160a5eff0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webmention-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

### Ajouté

- Le point de réception, route `phil_webmention_receive` : `source` et `target` encodés en formulaire en 8 Kio au plus,
  répondus `202`, `400`, `413`, `415` ou `429` avec `Retry-After` ; `Receiver`, qui vérifie la requête — une source
  publique, une cible du `TargetPolicy`, deux pages différentes — et garde la mention due, une paire renvoyée rendue
  due de nouveau, jusqu'à `max_due` ; `AdvertiseListener`, qui nomme le point de réception par un en-tête `Link` sur
  les pages HTML de `hosts`.
- `Verifier` et `phil:webmention:verify` : chaque source lue par `phil/safe-http` (adresses publiques, temps, octets et
  redirections bornés) ; `410` rend la mention disparue, une autre erreur garde une mention vérifiée et rejette une
  nouvelle, une source sans lien vers la cible la rejette ou la rend disparue ; `SourcePage` lit les liens du HTML par
  l'analyseur HTML5 de PHP, et le texte brut, et le premier h-entry pour son genre (réponse, mention j'aime, partage,
  signet), son `p-author`, un extrait de 500 caractères et son `dt-published`.
- `Mention`, `MentionStatus`, `MentionKind`, `Author` et `Text` : les transitions d'une mention, la décision d'un
  modérateur gardée par les vérifications suivantes, chaque texte d'un autre site rendu sûr et borné, aucune photo
  gardée ; `MentionRefused` et `InvalidStoredMention` sous `WebmentionException`.
- `ApprovalPolicy` avec `TrustedSources` (`trusted_sources`, `approve_all`), `TargetPolicy` avec `HostTargetPolicy`
  (`hosts`), et `Mentions` : les mentions montrées à côté d'une page, celles retenues, `decide()` et `forget()`.
- `EndpointDiscovery` (l'en-tête `Link`, puis le premier élément `link` ou `a`, résolu par rapport à l'adresse qui a
  répondu, publique seulement), `LinkHeader`, et `Sender` : `send()`, `sendFor()` avec la version précédente d'un
  contenu, et `targets()`, bornés par `max_targets`.
- `Domain\Contract\MentionStore`, avec `DbalMentionStore` sur une table (`MentionTables`, ajoutée au schéma que génère
  l'ORM par `MentionSchemaListener`) et `InMemoryMentionStore`.
- La configuration `hosts`, `trusted_sources`, `approve_all`, `max_due`, `max_targets`, `advertise`, `user_agent`,
  `timeout`, `max_bytes`, `store` et `connection`.
- Les cibles de fuzz `webmention-link-header` et `webmention-source-page`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle inscrit, `config/packages/phil_webmention.yaml` avec ses hôtes en
  commentaire, et la route du point de réception dans `config/routes/phil_webmention.yaml`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
