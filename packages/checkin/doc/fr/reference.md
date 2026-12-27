<!-- phil-dev source-sha256=931a4d830c158fa1c00bf1694f22aee1a5648d88ad163cbd28ee68cff7e9c982 -->
# Référence

## `Phil\Checkin`

| Type | Rôle |
|---|---|
| `CheckpointId` | L'endroit où un titre d'accès est scanné. |
| `DeviceId` | L'appareil sur lequel une lecture a été faite. |
| `ScanId` | L'identifiant d'une lecture, tiré par son appareil ; `generate()`. |
| `CredentialCode` | Ce qu'un appareil a lu ; `fingerprint()`, `estimatedBits()`. |
| `Credential` | Ce que représente un code : identifiant, libellé, points de contrôle, ouverture, fermeture, entrées, état ; `opens()`. |
| `CredentialStatus` | `Active` ou `Revoked`. |
| `CatalogEntry` | Un titre d'accès avec l'un de ses codes. |
| `Direction` | `In` ou `Out`. |
| `DeviceProfile` | `Kiosk`, `Scanner` ou `Desk`, avec la liste fermée de leurs actions ; `actions()`, `allows()`. |
| `DeviceAction` | Ce qu'un appareil peut faire : `CheckIn`, `CheckOut`, `WorkOffline`, `ShowHolder`, `SearchByName` ; `scan()`. |
| `ScanOutcome` | Ce qu'une lecture a décidé ; `changesAttendance()`. |
| `AdmissionPolicy` | La fenêtre anticipée et l'anti-retour ; `decide()`. |
| `Attendance` | Entrées, à l'intérieur, à vérifier, dernière entrée, dernière sortie et version ; `none()`, `restore()`, `after()`. |
| `CheckIn` | Une lecture d'un titre connu avec sa décision ; `decided()`, `restore()`. |
| `CheckInDesk` | L'enregistrement en ligne ; `scan()`. |
| `ScanResult` | Ce que répond le guichet, `toConfirm` pour une personne entrée alors que sa présence était à vérifier ; `collided()` pour un identifiant de lecture inscrit pour une autre lecture. |
| `CredentialResolvers` | Plusieurs résolveurs interrogés dans leur ordre. |
| `InMemoryCheckInLedger` | Un registre pour les tests ; `all()`, `admissionsOf()`. |

## `Phil\Checkin\Contract`

| Type | Rôle |
|---|---|
| `CredentialResolver` | Trouve le titre d'accès d'un code. |
| `CheckInLedger` | Garde les enregistrements et les fréquentations. |
| `AdmissionHistory` | Relit les admissions de titres d'accès, pour un bilan. |
| `CredentialCatalog` | Liste les titres d'accès d'un point de contrôle, en trouve un par identifiant. |

## `Phil\Checkin\Report`

| Type | Rôle |
|---|---|
| `PassReport` | Ce que sont devenues les passes de plusieurs jours : les jours de chacune, les passes de chaque jour, combien sont entrées tant de jours. |

## `Phil\Checkin\Offline`

| Type | Rôle |
|---|---|
| `ManifestIssuer` | Émet le manifeste d'un point de contrôle pour un appareil ; `issue()`. |
| `OfflineManifest` | Ce que télécharge un appareil ; `toArray()`. |
| `ManifestEntry` | Un titre d'accès d'un manifeste ; `toArray()`. |
| `OfflineScan` | Une lecture décidée hors ligne ; `of()`, `fromArray()`. |
| `OfflineBatch` | Lit un journal ; `read()`. |
| `OfflineSync` | Inscrit un journal ; `apply()`. |
| `SyncStatus` | `Recorded`, `Conflict`, `Duplicate`, `Collision` ou `Rejected`. |
| `SyncReport` | L'état de chaque lecture ; `count()`, `toArray()`, et les inscriptions écrites, `recorded()`. |

## `Phil\Checkin\Exception`

| Type | Rôle |
|---|---|
| `CheckinException` | Chaque exception de la bibliothèque. |
| `InvalidCheckin` | Une valeur dont la bibliothèque ne peut rien faire. |
| `InvalidOfflineBatch` | Un journal mal formé. |
| `LedgerContention` | Une lecture qui en rencontrait toujours d'autres. |
| `ManifestTooLarge` | Un catalogue au-delà de la limite du manifeste. |
| `WeakManifestCodes` | Un code trop faible pour un manifeste. |
