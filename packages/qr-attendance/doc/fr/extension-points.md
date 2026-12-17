<!-- phil-dev source-sha256=6fa6f81457292cb9ec54bfcf6b8925be85e6ce112f4eab97f626f39b5391b1ff -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Admettre les billets signés au poste | Donnez `Ticket\SignedTicketResolver` au `CheckInDesk` de phil/checkin, seul ou dans un `CredentialResolvers` après les résolveurs de l'application |
| Afficher le nom du détenteur sur un poste en ligne | Placez avant `SignedTicketResolver` un résolveur de l'application, qui trouve le libellé par l'identifiant du titre |
| Lire les billets révoqués dans le stockage de l'application | Implémentez `Ticket\RevocationListInterface` et passez-la à `SignedTicketResolver` |
| Vérifier les billets signés là où le réseau ne se rend pas | Bâtissez le `CheckInDesk` sur `SignedTicketResolver` avec une `RevocationList` copiée avant que le réseau tombe ; le poste dans le navigateur de phil/checkin-bundle ne les vérifie pas |
| Remplacer une clé de billet ou une clé de salle | Donnez au résolveur ou à `RoomCodes` la nouvelle clé avec les anciennes, dans l'ordre décrit pour les [billets signés](signed-tickets.md#rotation-des-clés) et les [codes de salle](room-codes.md#rotation-des-clés) |
| Décider autrement des lectures en salle | Passez une `AdmissionPolicy` de phil/checkin à `Room\RoomAttendance` |
| Garder les pointages ailleurs | Passez n'importe quel `CheckInLedger` de phil/checkin — le registre Doctrine de son bundle, ou celui de l'application |
| Dessiner les codes | Écrivez `CredentialCode::$value` ou `RoomCode::$value` avec phil/qr-code, ou tout autre générateur de codes QR |

Les classes sont finales : on les compose, on ne les étend pas. Chaque exception implémente
`Exception\QrAttendanceExceptionInterface`.
