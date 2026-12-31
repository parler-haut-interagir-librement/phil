<!-- phil-dev source-sha256=f6737caf4ae97db4d95b2e10ed6a081323a110e3c3d390f0b1ca1220b1131948 -->
# Certificats et comptes

Le certificat et le compte appartiennent à l'organisation qui remet les passes, pas à la personne qui installe le
paquet.

## Apple

1. Adhérez à l'Apple Developer Program, qui a des frais annuels.
2. Déclarez un identifiant de type de passe, `pass.` suivi d'un nom de domaine inversé, comme `pass.org.example.ticket`.
3. Créez son certificat à partir d'une demande de signature faite de votre côté : Apple ne voit jamais la clé privée.
4. Téléchargez le certificat intermédiaire Worldwide Developer Relations (WWDR) depuis la page de l'autorité de
   certification d'Apple. Apple en a plusieurs, par génération : prenez celui qui a émis votre certificat.
   Convertissez-le en PEM :

```sh
openssl x509 -inform der -in intermediate.cer -out wwdr.pem
```

`SigningIdentity::fromPem()` prend le certificat et sa clé ; `fromPkcs12()` prend le fichier `.p12` qu'exporte
Trousseaux d'accès. Un fichier `.p12` au vieux chiffrement est refusé par OpenSSL 3 et les versions suivantes :
exportez-le de nouveau, ou convertissez-le.

Les deux refusent une identité qui ne marcherait pas : la clé d'un autre certificat, un autre type de passe, une autre
équipe, le mauvais intermédiaire, un certificat expiré. `expiresAt()` dit quand le renouveler : après cette date, aucun
passe n'est fabriqué ni mis à jour, mais ceux déjà remis s'ouvrent encore.

## Google

1. Créez un compte d'émetteur dans la console Google Pay et Wallet. Son numéro commence chaque identifiant.
2. Dans Google Cloud, activez l'API Google Wallet, créez un compte de service, et une clé JSON pour ce compte.
3. Dans la console Google Pay et Wallet, ajoutez l'adresse du compte de service comme utilisateur.

Un compte d'émetteur neuf est en mode démo : seuls ses comptes d'essai peuvent ajouter ses passes. Demandez à Google
l'accès à la publication avant d'ouvrir la vente.

## Garder les secrets

La clé du certificat et son mot de passe, la clé du compte de service et les secrets d'`AuthenticationTokens` vont là où
l'application garde ses secrets, comme le coffre de Symfony : jamais dans le code, ni dans un dossier public. Aucun
objet qui en contient un ne se sérialise, et un affichage de débogage le cache.

Un secret pour `AuthenticationTokens` a 32 octets aléatoires ou plus :

```sh
openssl rand -hex 32
```
