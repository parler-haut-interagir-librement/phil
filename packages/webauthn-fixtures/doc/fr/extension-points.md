<!-- phil-dev source-sha256=97af4127d64e766151a1e6568814cb303e5031fabcedd36d0acdb948b4ad7c80 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

Les classes sont finales et ne reçoivent aucun service : un test change ce qu'elles écrivent par leurs arguments, non en
les étendant.

| Pour | Faites |
|---|---|
| Répondre avec une autre partie de confiance, origine, justificatif, drapeaux ou compteur | Passez-les à `Authenticator::assert()`, ou au constructeur de `Device` ; `Device::$counter` peut aussi être posé entre deux connexions |
| Casser une réponse d'une façon qu'aucun argument ne couvre | Passez `tamper` à `Authenticator::assert()`, ou décodez le JSON de `Device` et changez-le |
| Envoyer une déclaration d'attestation | Bâtissez-la dans la fermeture de `Device::registerAttested()`, à partir des octets qu'elle signe |
| Écrire du CBOR qu'aucune valeur valide ne donne | Concaténez les éléments de `CborWriter`, avec `head()` pour un en-tête qui ment |
