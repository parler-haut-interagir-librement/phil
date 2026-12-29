<!-- phil-dev source-sha256=7429b0c253b830cb461c5252ad8b2e78aa46b4f64e5901c3b01e94829f2382fe -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/checkin` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- `ScanResult::$toConfirm` : la personne est entrée alors que sa présence était à vérifier. Personne n'est retenu : le
  poste avertit l'équipe, qui regarde qui est entré.

### Modifié

- L'anti-retour ne refuse plus l'entrée d'une personne dont la présence est à vérifier. Des entrées épuisées sont
  toujours refusées.

### Corrigé

- Une personne revenue n'est plus simplement sortie quand sa sortie, lue hors ligne à une autre porte, est synchronisée
  après son retour : `Attendance::$toVerify` est vrai, jusqu'à la prochaine lecture faite en ligne. **Une liste de
  sécurité qui lit `inside` seul la manque encore : lisez `inside` ou `toVerify`.** La librairie ne trie pas selon
  l'horloge des appareils.
- Une telle sortie est inscrite avec `AlreadyAdmitted` comme conflit, et son statut est `Conflict` plutôt que `Recorded`.
- La sortie d'une personne dont la présence est à vérifier donne `CheckedOut` ; elle n'est plus refusée `NotInside`.
- `Attendance::$lastEntryAt` est l'entrée la plus récente, et non plus la dernière synchronisée, dans
  `InMemoryCheckInLedger` aussi.
- Une personne à l'intérieur dont la sortie est refusée, son titre révoqué ou la porte n'étant pas la sienne, est
  `toVerify` elle aussi : elle est peut-être partie quand même.
- `Attendance::restore()` prend quatre arguments facultatifs de plus, `lastExitAt`, `turnedAwayAt`, `lastOffline` et
  `exitRefusedAt` : un registre à vous qui les omet n'a jamais de présence à vérifier. Une entrée du manifeste hors ligne
  finit par `toVerify`.

## 0.3.1-alpha - 2026-12-22

### Corrigé

- Un manifeste hors ligne dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en
  a un : l'écart était d'une heure.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `Offline\SyncReport::recorded()` : les inscriptions que la synchronisation a écrites, `Recorded` et `Conflict`, dans
  l'ordre appliqué, et `SyncReport::add()` prend l'inscription écrite pour une lecture comme troisième argument.
- `DeviceProfile` (`Kiosk`, `Scanner`, `Desk`) et `DeviceAction` (`CheckIn`, `CheckOut`, `WorkOffline`, `ShowHolder`,
  `SearchByName`) : le genre d'appareil qui enregistre, avec la liste fermée de ce qu'il peut faire ; `actions()`,
  `allows()` et `DeviceAction::scan()`.
- `Offline\OfflineSync::apply()` prend le profil de l'appareil en quatrième argument facultatif, et rejette les lectures
  qu'il ne permet pas.

### Modifié

- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine.
  `InvalidCheckin` implémente `Phil\Ddd\Exception\DomainError` : une application l'attrape avec les autres erreurs du
  domaine d'un seul `catch`. `InvalidOfflineBatch`, `ManifestTooLarge`, `WeakManifestCodes` et `LedgerContention`, un
  lot mal formé, des limites du catalogue et une contention du registre, restent tels quels.

### Sécurité

- Ce qui suit une synchronisation peut lire les inscriptions écrites plutôt que les lectures envoyées. Un journal peut
  répéter un identifiant pour une autre lecture : le rapport nomme alors cet identifiant deux fois, et une application
  qui rapprocherait ses états des lectures par identifiant pourrait publier une lecture jamais inscrite, ou manquer celle
  qui l'a été.
- Les profils d'appareil ferment la liste de ce qu'un appareil peut faire, d'après la CVE-2026-131166 de pretix, où une
  borne pouvait chercher les participants par nom : un `Kiosk` fait entrer par le code, en ligne, et rien d'autre — ni
  sortie, ni manifeste, ni libellé, ni recherche par nom ; seul un `Desk` cherche par nom. Un journal envoyé sous un
  profil qui ne travaille pas hors ligne est rejeté en entier.
- Testé d'après la CVE-2026-127138 de pretix, une révocation contournée hors ligne : un titre d'accès révoqué reste dans
  le manifeste, marqué révoqué, et en est refusé une fois le réseau coupé ; une admission faite hors ligne sur un
  manifeste plus ancien que la révocation est inscrite avec `Revoked` comme conflit.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `Report\PassReport` : ce que sont devenues les passes de plusieurs jours — les jours où chaque passe est entrée,
  dans le fuseau horaire de l'événement, les passes de chaque jour, combien sont entrées aucun jour, un, deux ou tous
  les jours, celles entrées tous les jours et celles jamais entrées, et leurs admissions hors des jours du bilan ; de
  1 à 31 jours.
- `Contract\AdmissionHistory::admissionsOf()` : les admissions de titres d'accès relues dans l'ordre de leur lecture,
  pour un bilan ; implémenté par `InMemoryCheckInLedger`.

## 0.1.1-alpha - 2026-12-08

### Modifié

- `ScanId::generate()` donne un UUID v7 de `symfony/uid`, désormais requis, sous la forme RFC 9562 en minuscules
  (36 caractères, ordonnés par moment de création) au lieu de 32 chiffres hexadécimaux aléatoires ; il reste une valeur
  valide de `ScanId::of()`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `CheckpointId`, `DeviceId` et `ScanId` : des identifiants de 1 à 64 lettres, chiffres, `.`, `_`, `:` ou `-` ;
  `ScanId::generate()` tire 128 bits aléatoires.
- `CredentialCode` : ce qu'un appareil a lu, de l'UTF-8 valide sans caractères de contrôle, au plus 512 octets, jamais
  inscrit ; `fingerprint()`, son HMAC-SHA256 sous une clé ; `estimatedBits()`, sa force d'après sa longueur et son
  alphabet.
- `Credential` et `CredentialStatus` : l'identifiant de l'application, un libellé pour le personnel, les points de
  contrôle qu'il ouvre, son ouverture et sa fermeture, ses entrées — une par défaut, ou un nombre quelconque — et s'il
  est révoqué.
- `Attendance` : les entrées d'un titre, si son titulaire est à l'intérieur, la dernière entrée, et la version qui
  compte les enregistrements qui l'ont changée.
- `Direction`, `ScanOutcome` et `AdmissionPolicy` : les entrées et les sorties décidées dans un ordre fixe — révoqué,
  mauvais point de contrôle, sortie, pas encore ouvert avec une fenêtre anticipée, fermé, déjà admis sous
  l'anti-retour ou ses entrées épuisées, admis.
- `CheckIn` : une lecture d'un titre connu avec sa décision, la séquence d'une admission ou d'une sortie, et le
  conflit d'une lecture faite hors ligne.
- `CredentialResolver`, `CheckInLedger` et `CredentialCatalog`, les ports de l'application ; `CredentialResolvers`,
  plusieurs résolveurs interrogés dans leur ordre ; `CatalogEntry`, un titre avec l'un de ses codes.
- `CheckInDesk` et `ScanResult` : un code résolu, décidé et inscrit, refus compris, une fois par identifiant de
  lecture, décidé de nouveau jusqu'à trois fois quand une autre lecture du titre est inscrite d'abord ; une lecture
  renvoyée n'est rejouée que lorsque son titre, son point de contrôle, son appareil et sa direction correspondent à
  ceux de la lecture inscrite, et reçoit autrement la réponse `ScanOutcome::Collision`, sans que le résultat ni
  l'enregistrement soient inscrits.
- `InMemoryCheckInLedger`, un registre pour les tests.
- `ManifestIssuer`, `OfflineManifest` et `ManifestEntry` : les titres d'un point de contrôle pour un appareil, sous les
  empreintes de leurs codes avec une clé du manifeste, leur présence lue par tranches de 500, les libellés seulement
  sur demande, valide 12 heures par défaut et borné à 10 000 titres par défaut ; les codes de moins de 64 bits refusés
  par défaut, puisque le manifeste porte sa clé.
- `OfflineScan`, `OfflineBatch`, `OfflineSync`, `SyncStatus` et `SyncReport` : le journal d'un appareil lu, au plus 500
  lectures, et inscrit par instant avec la décision de l'appareil, un conflit quand le registre décide autrement, un
  doublon quand la même lecture est déjà inscrite, une collision quand son identifiant est inscrit pour une autre
  lecture, rejeté quand le titre est inconnu ou l'instant hors bornes ; la présence du registre suit ce qu'affirme
  l'appareil.
- `CheckinException`, implémentée par `InvalidCheckin`, `InvalidOfflineBatch`, `LedgerContention`, `ManifestTooLarge`
  et `WeakManifestCodes`.
- La cible de fuzz des journaux et le banc d'essai d'une lecture, d'une décision, d'une empreinte, d'un manifeste et
  d'un journal.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
