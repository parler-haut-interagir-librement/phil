<!-- phil-dev source-sha256=ee52acea02cba2b25b16a47a374d5fa77bd128c462e2222246862f6c23f75693 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Inventory` | Chaque secret de l'application, déclaré une fois, 256 au plus. |
| `SecretDefinition` | Un secret : retrait, âge maximal, propagation, générateur, impact, placement, testeurs, rechiffrement. |
| `RetirementPolicy` | Quand une clé précédente quitte son anneau : tout de suite, après une fenêtre, après un rechiffrement, jamais. |
| `RetirementKind` | `Immediately`, `After`, `AfterRewrap` ou `Forever`. |
| `KeyRing` | Les clés ordonnées d'un secret, à une révision. |
| `Key` | Une version d'un secret : son matériau, son état et ses moments. |
| `KeyState` | `Pending`, `Staged`, `Current` ou `Previous`. |
| `Rotator` | Les étapes d'une rotation, `advance()`, la compromission, l'état et le rapport. |
| `Step` | Une étape qu'`advance()` a prise, ou la raison de son arrêt. |
| `Advance` | Ce qu'`advance()` a fait à un secret. |
| `Compromise` | Ce qu'est devenu un secret parmi plusieurs compromis : son nouvel anneau, ou la raison pour laquelle ses clés servent encore. |
| `TestReport` | Ce que les testeurs ont dit d'une clé en scène. |
| `TestResult` | Ce qu'un testeur a dit. |
| `SecretStatus` | Où en est un secret : âge, dû, en retard, rotation en vol, retrait, clés compromises. |
| `KeyRingHmac` | Signe, vérifie en temps constant et donne les hachages de recherche sur un anneau. |
| `KeyRingDocument` | Un anneau en document JSON borné, écrit et lu strictement. |
| `Store\InMemoryKeyRingStore` | Les anneaux en mémoire. |
| `Store\FileKeyRingStore` | Les anneaux en fichiers écrits de façon atomique, mode 0600. |
| `Generator\GeneratorInterface` | Produit le matériau d'une nouvelle clé. |
| `Generator\RandomBytes` | Des octets aléatoires bruts, 32 par défaut. |
| `Generator\RandomText` | Un texte base64url aléatoire, 43 caractères par défaut. |
| `Contract\KeyRingStoreInterface` | Où les anneaux sont gardés. |
| `Contract\KeyTesterInterface` | Une vérification d'une clé en scène avant qu'elle signe. |
| `Contract\RewrapProgressInterface` | Ce qui reste chiffré sous une clé précédente. |
| `Contract\VerificationObserverInterface` | Prévenu d'une signature acceptée sous une clé précédente. |
| `Event\KeyCreated`, `Event\KeyStaged`, `Event\KeyPromoted`, `Event\KeyRetired` | Une étape prise, par secret et version. |
| `Event\SecretCompromised` | Un secret compromis : les versions compromises et celle qui signe désormais. |
| `Exception\SecretsRotationExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidConfiguration` | Une définition, un inventaire, un générateur, un magasin ou un algorithme hors de ses bornes. |
| `Exception\InvalidKeyRing` | Un anneau qui enfreint ses règles, ou un document qui ne se lit pas comme tel. |
| `Exception\InvalidStep` | Une étape qui ne peut pas être prise maintenant. |
| `Exception\StaleKeyRing` | Un anneau enregistré par-dessus une révision qu'un autre processus a dépassée. |
| `Exception\UnknownSecret` | Un secret non déclaré, ou pas initialisé. |
| `Exception\ForeignFailure` | Une exception venue d'ailleurs, par sa classe et son endroit, jamais son message. |
| `Exception\StorageFailure` | Un magasin qui n'a pas pu lire, verrouiller ou écrire. |
