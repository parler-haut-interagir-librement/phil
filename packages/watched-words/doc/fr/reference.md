<!-- phil-dev source-sha256=fb0591f21fc59dde01a10c68a0deeebef34aecfab4c3536e054f020a86e7df28 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Scanner` | Compile une liste de surveillance une fois et y balaie des textes ; essaie une entrée en brouillon sur un exemple. |
| `WatchList` | Les entrées d'un site, ses mots permis et ses réglages d'évasion. |
| `WatchedWord` | Une entrée : identifiant, motif, type, action, argument et casse. |
| `PatternKind` | Des mots ou une expression régulière. |
| `Action` | Bloquer, retenir, signaler, censurer, remplacer, lier ou étiqueter. |
| `Evasion` | Les astuces déjouées : leetspeak, lettres répétées, lettres sosies. |
| `ScanResult` | Les correspondances d'un balayage, le résultat du texte, ses étiquettes et ses segments réécrits. |
| `Hit` | Une correspondance : son entrée, son action, son argument, ses octets et son texte. |
| `Outcome` | Publier, retenir ou bloquer. |
| `Segment` | Un morceau de texte réécrit, brut ou un lien. |
| `JsonCodec` | Des listes de surveillance vers et depuis du JSON versionné, chaque champ vérifié. |
| `Exception\WatchedWordsExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidInput` | Une valeur jamais acceptée, avec l'entrée fautive. |
| `Exception\InvalidEncoding` | Une liste stockée que le codec refuse. |

Les classes sous `Internal\` replient, découpent et comparent les mots pour le scanner ; elles ne font pas partie de
l'API publique.
