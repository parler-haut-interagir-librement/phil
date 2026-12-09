<!-- phil-dev source-sha256=10cd96bffdd7e52d6902fd773c92c251de28cf4ecabdafc611f9c07780fce699 -->
# Sécurité

## Ce qui est vérifié

`Verifier::verifyAssertion()` lit les données client et les données d'authentificateur, puis vérifie, dans l'ordre :

1. Les données d'authentificateur ne portent aucune donnée de justificatif attesté : une assertion n'en a pas.
2. Les données client sont de type `webauthn.get`, répondent au défi, comparé en temps constant, et viennent d'une des
   origines données, pas d'un cadre d'une autre origine. Un membre `crossOrigin` autre que `false` compte comme tel.
3. Les données d'authentificateur sont pour l'empreinte SHA-256 de l'identifiant de la partie de confiance, comparée
   en temps constant.
4. L'utilisateur était présent, et vérifié sauf si le `Verifier` a été construit avec
   `requireUserVerification: false`.
5. La signature de la clé de la clé d'accès tient sur les données d'authentificateur suivies de l'empreinte SHA-256 des
   données client.
6. Un compteur qui avance quand l'authentificateur ou la clé d'accès gardée en tient un : un compteur qui reste ou
   recule trahit un authentificateur cloné.

`Verifier::verifyRegistration()` vérifie les points deux à quatre pour un `webauthn.create`, puis que les données
d'authentificateur portent un justificatif dont la clé COSE se lit comme une `PublicKey`. La déclaration
d'attestation revient à l'appelant, selon sa politique.

## Les clés

`PublicKey` lit trois sortes de clés : P-256 avec ES256, RSA d'au moins 2048 bits avec RS256, et Ed25519 avec EdDSA.
Toute autre courbe, taille ou algorithme est refusé. Un point P-256 hors de la courbe est refusé par OpenSSL à la
lecture de la clé. Une clé gardée de plus de 2048 octets est refusée avant d'être lue.

## Les bornes

- Le CBOR se lit avec des longueurs définies seulement, chaque longueur comparée aux octets restants, huit niveaux et
  1024 éléments au plus, aucune étiquette, aucun flottant, aucune clé en double, aucune clé texte que PHP changerait en
  entier.
- Les données d'authentificateur tiennent en 37 à 4096 octets, un identifiant de justificatif en 1 à 1023 octets, et
  rien après leur dernière partie.
- Les données client tiennent en 4096 octets au plus et quatre niveaux de JSON.
- Le base64url a une seule écriture pour chaque valeur : aucun remplissage, aucune espace, des bits inutilisés à zéro.

## Les limites

- Les options, les défis et leur usage unique, la recherche d'une clé d'accès par son identifiant et l'identifiant
  d'utilisateur reviennent à l'appelant : un défi auquel on peut répondre deux fois est un rejeu que la bibliothèque ne
  voit pas.
- Les messages des exceptions sont pour les journaux. Une page montre un seul refus, quoi qu'il ait échoué.
- Aucune déclaration d'attestation n'est lue : un paquet qui se fie à la marque d'un authentificateur la lit lui-même.
