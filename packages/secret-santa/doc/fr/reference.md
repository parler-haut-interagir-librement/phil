<!-- phil-dev source-sha256=a5d8e991d2f3d2d5c3020d1470b056f80e4ff02b93290483ff78c0bf0af73782 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Drawer` | Tire qui offre à qui sous des règles et une politique, à partir d'un générateur ou d'un germe. |
| `Repairer` | Rapièce un tirage après un retrait ou une arrivée tardive, et nomme les donneurs à prévenir. |
| `Constraints` | Qui ne peut pas offrir à qui : paires interdites, groupes écartés, cadeaux antérieurs. |
| `CyclePolicy` | Une seule boucle, une seule boucle quand on en trouve une, ou tout tirage complet. |
| `Draw` | Un tirage complet : le receveur et le donneur de chaque participant, ses paires et ses boucles. |
| `Pair` | Un cadeau : un donneur et un receveur. |
| `Repair` | Un tirage rapiécé et les donneurs dont le receveur a changé. |
| `DrawSeed` | Le germe secret d'un tirage vérifiable, son engagement et son moteur. |
| `JsonCodec` | Les tirages et les règles vers et depuis du JSON versionné, chaque champ vérifié. |
| `Exception\SecretSantaException` | Toute exception du paquet. |
| `Exception\InvalidInput` | Une valeur jamais acceptée. |
| `Exception\NoValidDraw` | Aucun tirage ni aucune réparation ne respecte les règles. |
| `Exception\InvalidEncoding` | Un tirage ou un ensemble de règles stocké que le codec refuse. |
