<!-- phil-dev source-sha256=1b11809c2574d0fe90a09f7bd7ed6cb5c208940d882953f7f63e671eec242903 -->
# Lire le corps d'une requête

L'autre sens : un site auquel un autre site envoie des données — le webhook d'un processeur de paiement, la
notification d'un terminal, un événement de sécurité poussé, un rapport de jetons divulgués — doit lire ce corps avant
de pouvoir le vérifier, et n'importe qui peut l'envoyer. `Request::getContent()` construit tout le corps en mémoire,
quelle que soit sa longueur ; un plafond vérifié après coup arrive trop tard, et un `Content-Length` vérifié d'abord
peut être absent, faux, ou remplacé par un transfert découpé.

```php
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;

try {
    $payload = RequestBody::read($request, 1_048_576);
} catch (RequestBodyTooLarge) {
    return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
}

// $payload is at most 1 MiB: verify its signature, then decode it.
```

## Ce qu'il fait

1. Le plafond va de 1 octet à `Limits::MAX_BYTES` (64 Mio) ; en dehors, `InvalidLimits`.
2. Un `Content-Length` fait de chiffres qui annonce plus que le plafond est refusé avec
   `RequestBodyTooLarge::declared()` avant qu'un octet soit lu. La longueur est comparée comme du texte, sans ses zéros
   de tête, pour qu'aucune longueur ne soit trop longue pour un entier. Un en-tête absent, vide ou fait d'autres
   caractères n'annonce rien.
3. Le flux du corps est lu jusqu'à un octet au-delà du plafond et pas plus loin, quoi qu'ait dit l'en-tête ; un octet
   au-delà donne `RequestBodyTooLarge::read()`. Un corps déjà lu par `getContent()` est relu à partir de la chaîne que
   la requête garde, sous le même plafond.

`RequestBodyTooLarge` porte le plafond dans `$maxBytes` ; son message nomme le plafond, jamais un octet du corps.
L'appelant choisit la réponse : un `413` le plus souvent, sinon le format d'erreur de son protocole.

## Ce qu'il ne couvre pas

- Le plafond du serveur et du mandataire placé devant lui : PHP-FPM, FrankenPHP ou nginx peuvent déjà garder le corps
  avant que PHP s'exécute. Réglez-les aussi (`client_max_body_size`, `post_max_size`).
- Les formulaires : Symfony analyse un corps `application/x-www-form-urlencoded` ou `multipart/form-data` dans
  `$request->request` avant tout contrôleur ; `RequestBody` lit un corps brut, du JSON, un JWT ou du texte.
- Le temps qu'un client lent prend pour envoyer son corps : c'est au serveur de le borner.
