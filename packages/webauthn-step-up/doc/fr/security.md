<!-- phil-dev source-sha256=bed99060b5f2274f460558aa44cdd896f559c64d9462ee34a5b7ca31410ac4a8 -->
# Sécurité

## Ce que `confirm()` vérifie

Dans l'ordre, en s'arrêtant au premier échec :

1. Le défi a été émis par `options()` pour cette personne et cette action, il est pris une seule fois, et il n'est pas
   plus vieux que le délai de la partie de confiance. Un défi dont l'heure est dans le futur est refusé aussi.
2. La réponse se lit : du JSON d'au plus 16 Kio et quatre niveaux, des membres en base64url canonique sans
   remplissage, un identifiant de justificatif de 1 à 1023 octets donné pareil dans `id` et `rawId`, une signature de
   1 à 1024 octets.
3. La clé d'accès est une de celles de la personne, comparée en temps constant.
4. Quand la réponse et la clé gardée ont toutes deux un identifiant d'utilisateur, ce sont les mêmes.
5. Les données client sont du JSON d'au plus 4 Kio et les données d'authentificateur comptent 37 à 4096 octets, ne
   portent aucun justificatif attesté, et leurs extensions, quand l'indicateur le dit, sont un seul élément CBOR qui
   remplit le reste.
6. Les données client sont de type `webauthn.get`, signent le défi émis, viennent d'une des origines de la partie de
   confiance, comparées caractère par caractère, et pas d'un cadre d'une autre origine, ce qu'un `topOrigin` trahit
   aussi.
7. Les 32 premiers octets des données d'authentificateur sont le SHA-256 de l'identifiant de partie de confiance.
8. L'utilisateur était présent et vérifié : un toucher sans NIP, empreinte ou visage est refusé. Une clé d'accès qui se
   dit sauvegardée dit aussi qu'elle peut l'être, et cette possibilité est celle que l'application a gardée, sauf si
   elle dit par null ne pas la connaître.
9. La signature tient sur les données d'authentificateur et le SHA-256 des données client.
10. Quand l'authentificateur tient un compteur, il a avancé depuis le dernier usage : un compteur qui reste ou recule
    peut être un authentificateur cloné.

Les étapes 5 à 10 sont le `Verifier` de phil/webauthn, les mêmes vérifications que la connexion de
`phil/identity-provider-bundle`.
Tout échec à partir de l'étape 2 donne le même `Refused` avec la raison `step_up.refused`, pour qu'une page ne dise
rien d'utile à un attaquant. Un échec à l'étape 1 donne `step_up.expired`.

## Lié à une action

Le défi est fait de 16 octets aléatoires suivis du SHA-256 du nom et des paramètres de l'action, séparé des autres
usages par le nom du paquet. Il est gardé sous un condensé de la personne et de l'action, et la réponse doit signer
exactement ce défi : la confirmation d'une action ne sert ni à une autre, ni à la même action avec d'autres
paramètres, ni à une autre personne. L'extension `txAuthSimple` de WebAuthn, faite pour cela, n'est plus offerte par
les navigateurs ; le condensé dans le défi fait son travail.

## Les clés

`Phil\Webauthn\PublicKey` lit trois sortes de clés : P-256 avec ES256, RSA d'au moins 2048 bits avec RS256, et
Ed25519 avec EdDSA. Toute autre courbe, taille ou algorithme est refusé. Un point P-256 hors de la courbe est refusé
par OpenSSL à la lecture de la clé. Une clé gardée de plus de 2048 octets est refusée avant d'être lue. Le CBOR se lit
avec des longueurs définies seulement, chaque longueur vérifiée contre les octets restants, huit niveaux et 1024
éléments au plus, sans étiquette, sans nombre flottant, sans clé en double. Ces lecteurs et les vérifications de la
réponse sont ceux de phil/webauthn, partagés avec `phil/identity-provider-bundle` ; ses
[notes de sécurité](https://github.com/parler-haut-interagir-librement/webauthn/blob/main/doc/fr/security.md) en
donnent les bornes.

## Les limites

- Le paquet vérifie seulement des assertions. L'enregistrement des clés d'accès, et la vérification de leur
  attestation, reviennent à l'application ou à sa bibliothèque WebAuthn.
- Deux requêtes qui consomment la même confirmation au même instant peuvent toutes deux la voir dans une session dont
  le gestionnaire ne la verrouille pas, comme `RedisSessionHandler`. Un magasin partagé par tous les serveurs, comme
  `Cache\CacheStore`, sous `Symfony\LockedStore`, ou un magasin avec son propre `consume()` atomique, ne la donne qu'à
  l'une d'elles.
- Un magasin partagé par toutes les sessions doit les séparer : `Cache\CacheStore` le fait par son
  `Contract\StoreScope`. Un magasin à vous, dans une base de données par exemple, met aussi dans sa clé ce qui identifie
  la connexion ; sinon une confirmation sert à toutes les sessions de la personne, et survit à sa déconnexion.
- Le paquet ne tient aucune limite de débit : une personne qui échoue à confirmer peut redemander, comme elle pourrait
  se reconnecter. Un site qui en veut une met un limiteur de débit de Symfony devant sa route de confirmation.
- L'application lit le corps de la requête avec une borne à elle ; le paquet refuse une réponse de plus de 16 Kio,
  mais seulement une fois qu'elle est en mémoire.
