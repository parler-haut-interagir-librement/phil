# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Admit signed tickets at the desk | Give `Ticket\SignedTicketResolver` to the `CheckInDesk` of phil/checkin, alone or in a `CredentialResolvers` after the application's own resolvers |
| Show the holder's name on an online desk | Place a resolver of the application, which finds the label by the credential's identifier, before `SignedTicketResolver` |
| Read the revoked tickets from the application's storage | Implement `Ticket\RevocationListInterface` and pass it to `SignedTicketResolver` |
| Check signed tickets where the network does not reach | Build the `CheckInDesk` on `SignedTicketResolver` with a `RevocationList` copied before the network goes; the browser desk of phil/checkin-bundle does not verify them |
| Replace a ticket key or a room key | Give the resolver or `RoomCodes` the new key with the old ones, in the order described in [signed tickets](signed-tickets.md#key-rotation) and [room codes](room-codes.md#key-rotation) |
| Decide room scans another way | Pass an `AdmissionPolicy` of phil/checkin to `Room\RoomAttendance` |
| Keep the check-ins elsewhere | Pass any `CheckInLedger` of phil/checkin — the Doctrine ledger of its bundle, or the application's own |
| Draw the codes | Write `CredentialCode::$value` or `RoomCode::$value` with phil/qr-code, or any QR code writer |

The classes are final: they are composed, not extended. Every exception implements
`Exception\QrAttendanceExceptionInterface`.
