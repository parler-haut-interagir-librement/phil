<!-- phil-dev source-sha256=ac3458d18eac5746a1462505ee54234d457b2f914bf2b2b9592be3b843c4a24d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `KeyId` | Le nom d'une clé, écrit dans chaque code qu'elle signe : de 1 à 16 lettres minuscules ou chiffres. |
| `Ticket\SigningKey` | La clé secrète Ed25519 qui signe les billets : `generate()`, `fromSecretKey()`, `fromBase64()`, `toBase64()`, `verifyingKey()`, `sign()`. |
| `Ticket\VerifyingKey` | La clé publique Ed25519 qui vérifie les billets : `of()`, `fromBase64()`, `toBase64()`, `verifies()`. |
| `Ticket\SignedTicketIssuer` | Écrit le code signé d'un titre d'accès : `issue()`. |
| `Ticket\SignedTicketResolver` | Le `CredentialResolver` qui lit le code d'un billet signé, par 1 à 16 clés de vérification et une liste de révocation. |
| `Ticket\RevocationListInterface` | Les billets retirés avant leur fermeture : `isRevoked()`. |
| `Ticket\RevocationList` | Une liste de révocation en mémoire, à partir des identifiants que l'application a lus. |
| `Room\RoomKey` | Le secret des codes de salle, de 32 à 64 octets : `generate()`, `of()`, `fromBase64()`, `toBase64()`, `mac()`. |
| `Room\RoomCodes` | Écrit le code d'un point de contrôle pour la fenêtre courante, `current()`, et lit un code lu, `verify()`. |
| `Room\RoomCode` | Le code affiché : son texte, son point de contrôle, sa fenêtre et le moment de dessiner le suivant. |
| `Room\RoomCodeCheck` | Ce que la lecture d'un code de salle a trouvé : son statut et, s'il est valide, son point de contrôle. |
| `Room\RoomCodeStatus` | Valide, expiré ou invalide. |
| `Room\RoomAttendance` | Consigne la présence d'un participant qui a lu un code de salle : `attend()`. |
| `Room\RoomScan` | Le statut du code lu, son point de contrôle, le `ScanResult` du poste, et `isAdmitted()`. |
| `Exception\QrAttendanceExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidQrAttendance` | Une clé, un titre à signer ou un réglage de code de salle avec lequel le paquet ne peut pas travailler. |
