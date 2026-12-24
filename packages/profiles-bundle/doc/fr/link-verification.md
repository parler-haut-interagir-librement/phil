<!-- phil-dev source-sha256=e1990b2dcad494be752c364ac890713d52b1fb91f8f33c63c95457e0ef5a9801 -->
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

Les marques sont écrites sur le profil tel qu'il est gardé une fois toutes les pages vérifiées, par
`ProfileRepositoryInterface::markVerified()`, en une seule étape atomique : un lien que le membre a retiré entre-temps
n'est pas rétabli, et un profil effacé entre-temps reste effacé. Le dépôt Doctrine relit la ligne sous un verrou
d'écriture, dans la transaction qui écrit les marques ; un dépôt de l'application donne la même garantie à sa façon.

## Ce qui est lu

Le `HttpLinkChecker` du bundle récupère chaque page avec le client HTTP de Symfony :

- le client enveloppé dans `NoPrivateNetworkHttpClient`, pour que ni un lien ni une redirection n'atteigne une adresse
  privée ou locale ;
- un `GET` qui demande du HTML, trois redirections au plus, cinq secondes pour répondre et dix en tout ;
- une page qui répond 200 avec `text/html` ou `application/xhtml+xml`, lue jusqu'à 512 Kio ; toute autre réponse, ou un
  échec, ne renvoie pas ;
- une page dont l'arbre prendrait trop de mémoire ou de temps, comme `HtmlGuard` de `phil/safe-http` le dit avant de
  l'analyser, ne renvoie pas non plus ;
- une page servie, après les redirections, depuis une autre origine que celle du lien — un autre hôte, port ou schéma —
  ne renvoie pas non plus : ses liens ne prouvent rien de l'adresse donnée par le membre. Seul le passage de `http` à
  `https` sur le même hôte est suivi.

Le HTML est analysé par l'extension DOM de PHP comme un navigateur l'analyse. Les éléments `<a>` et `<link>` dont le
`rel` contient le jeton `me`, sans tenir compte de la casse, donnent leur `href`, résolu par rapport à l'adresse
d'où la page est servie, après les redirections ; une adresse qui n'est pas une adresse Web sur un hôte public est ignorée, et 500 liens au plus sont gardés. La
cible est comparée avec `phil/url`, sur la forme canonique des deux adresses.

## Un autre vérificateur

Une application qui vérifie les liens autrement — par un mandataire, depuis un cache — implémente
`LinkCheckerInterface::linksBack()` et nomme son service dans `link_verification.checker`.
