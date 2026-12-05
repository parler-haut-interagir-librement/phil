<!-- phil-dev source-sha256=cdc19683a7af77d5cc9762ed57306565d6e7d4d35d02db3b1cc8684985a45146 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secrets-rotation` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `Inventory` de 256 secrets au plus et `SecretDefinition` : politique de retrait, âge maximal, délai de propagation,
  générateur, impact, placement, testeurs et progrès du rechiffrement.
- `KeyRing` et `Key` : la clé courante, celle en scène, les précédentes de la plus récente et celle en attente ; une seule
  courante, une seule rotation en vol, 32 clés au plus, des versions jamais données deux fois ; `materials()` pour le
  secret d'un cadriciel et ses replis, `lookupKeys()` pour une recherche à clé.
- `Rotator` : `create()`, `stage()`, `test()` et `promote()` comme AWS Secrets Manager, puis `retire()`, chacune
  enregistrée à la révision lue et rejouable ; `advance()` pour une tâche quotidienne ; `compromise()` d'une clé ou d'un
  anneau entier et `compromiseAll()` ; `status()` et `report()` avec l'âge, la rotation due ou en retard, la rotation en
  vol, le prochain retrait et les clés compromises.
- `RetirementPolicy` : `immediately()`, `after()`, `afterRewrap()` et `forever()` ; les clés compromises ne se retirent
  jamais.
- `KeyRingHmac` : signature sous la clé courante, vérification en temps constant sous chaque clé qui vérifie, hachages de
  recherche, observateur des signatures sous une clé précédente ; MD5 et SHA-1 refusés.
- `Store\InMemoryKeyRingStore`, `Store\FileKeyRingStore` (mode 0600, verrou, renommage atomique) et `KeyRingDocument`,
  un document JSON de 256 Kio au plus lu strictement.
- `Generator\RandomBytes` et `Generator\RandomText` ; les événements `KeyCreated`, `KeyStaged`, `KeyPromoted`,
  `KeyRetired` et `SecretCompromised`, par identifiant seulement.
- Les ports `KeyRingStoreInterface`, `KeyTesterInterface`, `RewrapProgressInterface` et
  `VerificationObserverInterface` ; les exceptions sous `Exception\`.
- Matériaux cachés des vidages, clés et anneaux qui refusent la sérialisation de PHP.
- La cible de fuzz `key-ring-document` et le banc `KeyRingBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
