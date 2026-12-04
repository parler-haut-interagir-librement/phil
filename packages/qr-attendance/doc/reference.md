# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `KeyId` | The name of a key, written in every code it signs: 1 to 16 lowercase letters or digits. |
| `Ticket\SigningKey` | The Ed25519 secret key that signs tickets: `generate()`, `fromSecretKey()`, `fromBase64()`, `toBase64()`, `verifyingKey()`, `sign()`. |
| `Ticket\VerifyingKey` | The Ed25519 public key that checks tickets: `of()`, `fromBase64()`, `toBase64()`, `verifies()`. |
| `Ticket\SignedTicketIssuer` | Writes the code of a credential, signed: `issue()`. |
| `Ticket\SignedTicketResolver` | The `CredentialResolver` that reads a signed ticket code, by 1 to 16 verifying keys and a revocation list. |
| `Ticket\RevocationListInterface` | The tickets withdrawn before they close: `isRevoked()`. |
| `Ticket\RevocationList` | A revocation list in memory, from the identifiers the application read. |
| `Room\RoomKey` | The secret of the room codes, 32 to 64 bytes: `generate()`, `of()`, `fromBase64()`, `toBase64()`, `mac()`. |
| `Room\RoomCodes` | Writes the code of a checkpoint for the current window, `current()`, and reads a scanned one, `verify()`. |
| `Room\RoomCode` | The code shown: its text, its checkpoint, its window and when to draw the next one. |
| `Room\RoomCodeCheck` | What reading a room code found: its status and, when it is valid, its checkpoint. |
| `Room\RoomCodeStatus` | Valid, expired or invalid. |
| `Room\RoomAttendance` | Records the presence of an attendee who scanned a room code: `attend()`. |
| `Room\RoomScan` | The status of the code scanned, its checkpoint, the desk's `ScanResult`, and `isAdmitted()`. |
| `Exception\QrAttendanceExceptionInterface` | Every exception of the package. |
| `Exception\InvalidQrAttendance` | A key, a credential to sign or a room code setting the package cannot work with. |
