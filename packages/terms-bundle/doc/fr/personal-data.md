<!-- phil-dev source-sha256=1ba4d9e4dab81657255d0c0f3565d0c208643ce34568c2075bef10fab1e72e21 -->
# Renseignements personnels

## Ce que conserve une acceptation

| Colonne | Quoi |
|---|---|
| `member` | L'identifiant stable du membre, tel que le donne `member_resolver` ; jamais une adresse courriel avec le résolveur par défaut |
| `policy`, `version` | La version acceptée |
| `accepted_at` | Quand, selon l'horloge, gardé en UTC |
| `channel` | `signup`, `form`, `api` ou `import` |
| `network` | Quand `network` est activé, le réseau de l'adresse de la requête ; sinon rien |
| `locale`, `text_sha256` | La locale du texte montré et le SHA-256 de son HTML ([Acceptation](acceptance.md#prouver-le-texte-accepté)) ; `NULL` sur une acceptation consignée avant 0.3 |

L'adresse elle-même n'est jamais conservée. Quand `network` est activé, `phil/ip-anonymizer` la tronque par défaut à
un /24 pour IPv4 et à un /48 pour IPv6 ; un texte qui n'est pas une adresse ne conserve rien. Une application qui veut
un autre traitement — une empreinte avec clé, un réseau plus large — implémente `AddressMasker`.

On ne fait jamais qu'ajouter des acceptations : une acceptation plus récente s'ajoute aux précédentes, qui restent la
trace de ce qui a été accepté et quand. Le bundle n'en met jamais une à jour, et ne les retire que pour un effacement.

## Ce que conserve un rappel

Les rappels planifiés notent, dans `phil_terms_reminder`, le membre, la politique, la version et le jour, dans le fuseau du site, où
chaque rappel a été envoyé, pour qu'une exécution livrée deux fois rappelle un membre une fois par jour. Chaque
exécution supprime les notes des jours précédents : une note est gardée jusqu'à l'exécution suivante.

## Exportation et effacement

Avec `phil/privacy-bundle`, `AcceptancesPrivacy` est le module `terms` d'une demande d'accès ou d'effacement, pour le
membre que nomme la personne concernée : l'exportation énumère chaque acceptation — politique, version, moment, canal,
réseau, locale et SHA-256 du texte —, l'effacement les supprime toutes, avec les notes de rappel du membre, et signale les stockages
`phil_terms_acceptance` et `phil_terms_reminder` comme supprimés. Il s'exécute de nouveau sur un membre déjà effacé
avec le même rapport.

## Versions

Les versions contiennent les textes des politiques et rien sur les membres.
