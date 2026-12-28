<!-- phil-dev source-sha256=e4fad850f8a602992c0f85722d73cd6e5b8c4bda6aa89dfb14cc0f6315f2bc77 -->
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
enregistrement. Sur MySQL et MariaDB, les colonnes prennent une collation binaire qui ne complète pas,
`utf8mb4_0900_bin` (MySQL 8.0.17 ou plus récent) ou `utf8mb4_nopad_bin` (MariaDB) : deux éléments qui diffèrent par la
casse, l'accent ou des espaces finaux restent deux. Chaque identifiant est comparé octet par octet quelle que soit la
collation de la table ; un élément qu'une table sous une autre collation ne peut pas garder à côté d'un autre est
refusé par `IdentityCollision`, jamais écrit par-dessus. Deux imports du même élément en même temps écrivent tous deux sa ligne :
l'insertion refusée par la clé devient une mise à jour, dans une transaction imbriquée qui garde vivante la transaction
de l'application sur PostgreSQL.

### Migrer depuis 0.1

Sur MySQL et MariaDB, la migration change la collation de chaque colonne de texte de `utf8mb4_bin` à celle ci-dessus.
Sous `utf8mb4_bin`, aucune paire de clés ne pouvait différer par des espaces finaux seulement : le changement ne peut
pas échouer sur des doublons. Un élément importé sous `42 ` alors que `42` était là a mis à jour, ou relié,
l'enregistrement de `42`, et inversement : listez les lignes dont `source_id` finit par une espace, vérifiez les
enregistrements vers lesquels elles pointent, et importez ces éléments de nouveau.

```sql
SELECT origin, kind, source_id, target_id FROM phil_content_transfer_identities WHERE source_id LIKE '% ';
```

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

Rien ne s'efface tout seul : lancez `phil:content-transfer:purge` chaque jour. Elle retire les paquets plus vieux que
`import.retention_days`, même ceux que `keep_packages` garde, et leurs reçus, sauf le dernier importé de chaque site,
gardé sans son paquet. La table des correspondances reste : sans elle, le prochain import recopierait tout.

## Sauvegardes

Sauvegardez et restaurez les tables du bundle avec les contenus qu'elles nomment. Si seules les tables reviennent en
arrière, les pages importées depuis sont inconnues, et importer de nouveau leur paquet les crée en double. Si seuls les
contenus reviennent en arrière, un élément dont le contenu manque est créé de nouveau, ce qui est voulu. Après une
restauration partielle, lancez l'import avec `--dry-run` et vérifiez les éléments à créer.
