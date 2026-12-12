<!-- phil-dev source-sha256=c05a7c4a484f1c8f39819e8008fabb42925146013dc03f358eb9f320cee94de4 -->
# Stockage

## La table des correspondances

`phil_content_transfer_identities` garde, pour chaque site source, l'enregistrement du site cible qu'est devenu chaque
élément :

| Colonne | Type | Ce qu'elle garde |
|---|---|---|
| `origin` | string(100) | L'identifiant du site source. |
| `kind` | string(32) | Le genre de l'élément. |
| `source_id` | string(191) | L'identifiant de l'élément sur le site source. |
| `target_id` | string(191) | L'identifiant de l'enregistrement sur le site cible. |

La clé primaire est `origin`, `kind`, `source_id` ; un index sur `kind`, `target_id` retrouve l'élément d'où vient un
enregistrement. Sur MySQL et MariaDB, les colonnes prennent la collation `utf8mb4_bin` : deux éléments qui diffèrent
par la casse ou l'accent restent deux. Deux imports du même élément en même temps écrivent tous deux sa ligne :
l'insertion refusée par la clé devient une mise à jour, dans une transaction imbriquée qui garde vivante la transaction
de l'application sur PostgreSQL.

## Les reçus

`phil_content_transfer_receipts` garde une ligne par paquet reçu :

| Colonne | Type | Ce qu'elle garde |
|---|---|---|
| `id` | string(26) | Un ULID, dans l'ordre de réception. |
| `origin` | string(100) | Le site d'où vient le paquet. |
| `source` | string(100), null | La source configurée d'où il a été tiré ; null pour un fichier. |
| `sha256` | string(64) | L'empreinte du document tel que reçu. |
| `exported_at`, `received_at` | datetime, UTC | Quand il a été exporté, et reçu. |
| `items` | integer | Combien d'éléments il contient. |
| `allow_localhost` | boolean | S'il a été lu avec des adresses de base sur localhost. |
| `imported_at` | datetime, UTC, null | Quand il a été importé la dernière fois. |
| `report` | text, null | Le nombre de chaque action et des liens restés, en JSON. |
| `package` | text (`LONGTEXT` sur MySQL), null | Le document, jusqu'à ce qu'il soit libéré après son import. |

Une ligne que le bundle n'écrit jamais — une action inconnue, un nombre qui n'en est pas un, un instant qui n'en est
pas un — est refusée par `StoredReceiptUnreadable`.

## Ce qui est gardé

Un paquet contient ce que le site source a choisi de donner : titres, corps, octets des fichiers médias. Il reste dans
sa table de sa réception à son import, puis il est libéré ; son reçu ne garde que son origine, son empreinte, ses
instants et ses nombres. `keep_packages: true` le garde, pour l'importer de nouveau sans nouveau tirage.
