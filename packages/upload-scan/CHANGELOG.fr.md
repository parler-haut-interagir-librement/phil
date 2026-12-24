<!-- phil-dev source-sha256=84231090d2d4b5b5f031d6ac8ecda7cc63f514de4d08c133d4e701748795a9fe -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/upload-scan` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- La documentation demande ClamAV 1.5.5, ou 1.4.7 sur la ligne 1.4, les versions de sécurité du 2026-11-18 : elles
  corrigent dix vulnérabilités qu'ont les versions qu'elle nommait. Mettez votre clamd à jour.

## 0.1.2-alpha - 2026-12-15

### Sécurité

- `ClamdScanner` prenait `stream: OK` pour un fichier sain quand une écriture avait échoué avant que clamd reçoive le
  fichier entier — la commande, un bloc ou le bloc de longueur nulle qui le termine —, et ignorait le résultat de cette
  dernière écriture : une telle réponse est désormais un résultat d'erreur, `clamd answered clean before it received
  the whole file.`. Une erreur ou une détection que clamd répond plus tôt, comme pour un fichier au-delà de son
  `StreamMaxLength`, est conservée.

## 0.1.1-alpha - 2026-11-20

Une analyse qui n'a pas pu lire le fichier entier, ou la réponse entière de clamd, est un résultat
d'erreur, jamais un fichier sain.

### Ajouté

- La documentation de clamd sur un socket Unix local : `LocalSocket`, son groupe et son mode, l'utilisateur sous lequel
  PHP s'exécute, systemd et les conteneurs.
- La documentation des archives et des limites de clamd — `MaxScanSize`, `MaxFileSize`, `MaxFiles`, `MaxRecursion` et
  `AlertExceedsMax`, sans lequel une archive au-delà d'une limite revient saine — et des versions avec lesquelles
  analyser, ClamAV 1.5.4 ou plus récent, ou 1.4.6 sur la branche 1.4.
- La [correspondance avec l'ASVS 5.0](doc/fr/asvs.md).
- Des tests d'intégration avec un vrai clamd : le fichier de test trois archives plus bas, et une archive au-delà de
  `MaxFiles`, avec et sans `AlertExceedsMax`.

### Sécurité

- Une réponse de clamd sans son octet nul, comme `stream: OK` suivi d'une connexion fermée, était lue comme saine :
  c'est un résultat d'erreur, `clamd closed the connection before the end of its answer.` ; une réponse de 4 096 octets
  sans octet nul est aussi une erreur. `ping()` répond `false` et `version()` `null` pour une réponse tronquée.
- Un flux source qui expirait, ou ne donnait plus rien sans être terminé, était pris pour la fin du fichier, et le
  début du fichier était analysé et trouvé sain : `ClamdScanner` et `FakeScanner` répondent un résultat d'erreur et
  n'envoient aucun dernier morceau.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Scanner`, le port d'un antivirus : `scanStream()`, le flux entier, un flux repositionnable rembobiné d'abord et un
  flux qui ne peut être rembobiné refusé une fois lu, et `scanPath()`, un résultat d'erreur plutôt qu'une exception pour
  un fichier qui n'a pas pu être analysé ; `ScannerProbe`, `ping()` et `version()` pour une vérification de santé.
- `ScanResult` et `ScanStatus` : sain, infecté avec sa signature, ou une erreur avec sa raison, chaque texte de 1 à 255
  octets d'ASCII imprimable.
- `ScanPolicy`, `OnScanError` et `Decision` : un fichier sain accepté, un fichier infecté rejeté, un fichier qui n'a
  pas pu être analysé rejeté ou accepté et signalé.
- `ClamdScanner` : le protocole de clamd parlé par la bibliothèque, `zINSTREAM` en morceaux de 64 Kio par défaut, une
  limite de taille de 25 Mio par défaut, un délai sur chaque lecture et écriture, une connexion par commande, `PING` et
  `VERSION` ; `ClamdScanner::at()` pour une adresse `unix://` ou `tcp://`.
- `ClamdConnector`, le port de la connexion à clamd, et `SocketConnector`, un socket Unix ou TCP avec un délai de
  connexion.
- `ClamdResponse`, le lecteur des réponses de clamd : un résultat quels que soient les octets, `FOUND` toujours une
  infection ; sa cible de fuzz `clamd-response`.
- `NullScanner`, qui trouve chaque fichier sain, et `FakeScanner`, qui trouve la chaîne de test EICAR et les aiguilles
  données, répond une erreur donnée, ou est injoignable.
- `UploadScanException`, implémentée par `InvalidArgument` et `ScannerUnavailable`.
- Le banc d'essai d'un fichier de 1 Mio mis en trames pour clamd, du faux analyseur sur ce fichier, et d'une réponse
  lue.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
