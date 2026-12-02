<!-- phil-dev source-sha256=65bfab3c84c4e72550c804185fb78f09f421e4a88fe2ef4f5ee358db5f6d9eb1 -->
# Vérification des liens

Un lien est vérifié quand la page où il mène renvoie vers la page du profil par un lien `rel="me"`, comme Mastodon
vérifie les liens d'un profil. L'application marque alors le lien `rel="me"` sur sa page, et `personJsonLd()` le
range dans `sameAs` quand il est public.

```yaml
phil_profiles:
    link_verification: { enabled: true }
```

```php
use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\Url\Url;

$verified = $verifier->verify('member-17', Url::fromString('https://example.org/members/member-17'));
```

`verify()` vérifie chaque lien du profil, puis marque comme vérifiés, au moment de l'horloge, ceux dont la page
renvoie, et retire la marque aux autres. Elle retourne les liens vérifiés. Chaque page est récupérée : exécutez-la dans
un *handler* de message de l'application, jamais pendant une requête — un message qui porte l'identifiant du membre, le
*handler* construisant l'adresse de la page du profil.

Le profil est relu une fois toutes les pages vérifiées : un lien que le membre a retiré entre-temps n'est pas
rétabli, et un profil effacé entre-temps reste effacé.

## Ce qui est lu

Le `HttpLinkChecker` du bundle récupère chaque page avec le client HTTP de Symfony :

- le client enveloppé dans `NoPrivateNetworkHttpClient`, pour que ni un lien ni une redirection n'atteigne une adresse
  privée ou locale ;
- un `GET` qui demande du HTML, trois redirections au plus, cinq secondes pour répondre et dix en tout ;
- une page qui répond 200 avec `text/html` ou `application/xhtml+xml`, lue jusqu'à 512 Kio ; toute autre réponse, ou un
  échec, ne renvoie pas.

Le HTML est analysé par l'extension DOM de PHP comme un navigateur l'analyse. Les éléments `<a>` et `<link>` dont le
`rel` contient le jeton `me`, sans tenir compte de la casse, donnent leur `href`, résolu par rapport à l'adresse de la
page ; une adresse qui n'est pas une adresse Web sur un hôte public est ignorée, et 500 liens au plus sont gardés. La
cible est comparée avec `phil/url`, sur la forme canonique des deux adresses.

## Un autre vérificateur

Une application qui vérifie les liens autrement — par un mandataire, depuis un cache — implémente
`LinkCheckerInterface::linksBack()` et nomme son service dans `link_verification.checker`.
