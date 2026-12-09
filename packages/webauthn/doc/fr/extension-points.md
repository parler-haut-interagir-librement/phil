<!-- phil-dev source-sha256=52dcc91ed2fe52f4054633fd0b09bf474cf597cb891caae46d3f41159c535d11 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Trouver la clé d'accès qui répond | La chercher par l'identifiant de justificatif, puis donner sa `PublicKey` et son compteur à `Verifier::verifyAssertion()` |
| Garder une clé d'accès sous l'une ou l'autre forme | Garder sa clé COSE pour `PublicKey::fromCose()`, ou le SubjectPublicKeyInfo du navigateur pour `PublicKey::fromSpki()` |
| Se fier à la marque d'un authentificateur | Lire la déclaration d'attestation à côté de `Verifier::verifyRegistration()`, qui la laisse à l'appelant |
| Accepter un toucher sans NIP ni biométrie | Construire le `Verifier` avec `requireUserVerification: false` |
| Inscrire les preuves d'une connexion | Prendre `VerifiedAssertion::keyMethod()`, et `mfa` quand `userVerified` est vrai |
| Attraper tous les échecs d'un coup | Attraper `Exception\WebauthnException` |
