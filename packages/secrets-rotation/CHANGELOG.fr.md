<!-- phil-dev source-sha256=d62726e1fda52de50544e201c27808b13bd5574ee9aa89f86a045cbcc50cb9ef -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secrets-rotation` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Sécurité

- `compromiseAll()` s'arrêtait au premier secret en échec, un anneau endommagé ou plein, et laissait aux suivants leurs
  clés qui avaient fui, et qui vérifiaient encore. Chaque secret est maintenant essayé avant que le premier échec soit
  levé.
- Les rotations pouvaient remplir un anneau jusqu'à ses 32 clés, après quoi sa clé qui avait fui ne pouvait plus être
  compromise. Aucune rotation ne commence plus dans un anneau de 24 clés ou plus : les dernières places sont pour les
  compromissions.

### Ajouté

- `Rotator::compromiseEach()` et `Rotator::compromiseInventory()`, qui donnent une `Compromise` par secret : son nouvel
  anneau, ou la raison pour laquelle ses clés servent encore. Un secret qu'un autre processus a dépassé est essayé une
  fois de plus.
- `Rotator::hasRings()` : si le magasin contient un anneau de l'inventaire, même endommagé.
- `SecretDefinition::outrunsRetirement()` : si les rotations remplissent l'anneau plus vite que ses clés ne se retirent.
- `Exception\ForeignFailure` : une exception venue d'ailleurs, par sa classe et son endroit, jamais son message.

### Modifié

- **Un anneau de 24 à 32 clés ne tourne plus**, tant que des clés précédentes ne se retirent pas : voir la
  [mise à niveau](doc/fr/upgrading.md).
- Le refus d'un anneau plein dit ce qui fait de la place : une politique de retrait plus courte, ou un âge maximal plus
  long.
- `FileKeyRingStore::load()` nomme le secret dont le fichier ne se lit pas.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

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
