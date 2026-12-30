<!-- phil-dev source-sha256=54e3f28f3e041258215fba0d4f46ecadaa6ebddeda0d9ee047da914007c69fd3 -->
<!-- phil-dev source-sha256=0 -->
# Utilisation

## Mise en place

```php
$links = new ShareLinks(
    links: $linkStore,
    visits: $visitStore,
    salts: $dailySalts,
    tokens: new TokenHasher($secret),
    hierarchy: $hierarchy,
    policy: $sharingPolicy,
    listener: $thresholdListener,
);
```

Le secret fait au moins 32 octets et ne change pas : les jetons sont retrouvés par leur hachage sous ce secret, donc
un nouveau secret ferme tous les liens. `hierarchy`, `policy` et `listener` sont facultatifs ; sans eux, un lien
n'ouvre que sa propre ressource, le partage n'est jamais désactivé, et les alertes sont consignées sans que personne
soit averti. `defaultLifetime` change les 30 jours que dure un lien quand son propriétaire ne donne pas d'expiration.

## Créer un lien

```php
$issued = $links->create(
    id: 'l-1',
    label: 'Press, morning daily',
    resource: new SharedResource('document', '42'),
    createdBy: 'owner',
    now: $now,
);
```

`$issued->token` est la seule copie du jeton : montrez l'adresse au propriétaire une fois, puis oubliez-la. Mettez le
jeton dans le chemin, `/s/{token}`, jamais dans la chaîne de requête. Le lien ne garde que `tokenHash`.

Le libellé nomme qui reçoit le lien, pour la page qui les liste. La ressource est le type propre à l'application, un
nom en minuscules, et son identifiant.

| Argument | Effet |
|---|---|
| `expiresAt` | Le moment où le lien cesse d'ouvrir ; 30 jours après sa création par défaut |
| `neverExpires: true` | Un lien sans expiration, demandé explicitement ; il ne peut pas venir avec `expiresAt` |
| `password` | Un mot de passe que le visiteur tape, gardé seulement sous forme de hachage ; jamais vide, 4096 octets au plus |
| `includeDescendants: true` | Le lien ouvre la ressource et chaque ressource sous elle |
| `alertThreshold` | Le nombre d'ouvertures au-delà duquel le propriétaire est averti, une fois |

`create()` lance `SharingRefused` quand le partage est désactivé pour la ressource ou un conteneur au-dessus d'elle, et
`InvalidShareLink` quand l'identifiant est pris ou qu'un argument enfreint sa règle.

## Ouvrir un lien

```php
$opening = $links->open($token, $requested, $now, password: $typedPassword, visitor: new Visitor($ip, $userAgent));

if (!$opening->isGranted()) {
    return match ($opening->refusal) {
        Refusal::PasswordRequired, Refusal::WrongPassword => $this->askForThePassword($opening->link),
        Refusal::Expired, Refusal::Revoked => $this->linkClosed(),
        default => $this->notFound(),
    };
}
```

Les vérifications se font dans cet ordre : le jeton, la révocation, l'expiration, le mot de passe, la politique, puis
la portée. Un visiteur sans le mot de passe n'apprend donc ni ce que couvre le lien ni si le partage a été désactivé.
Une ouverture refusée garde le lien quand il a été trouvé, pour qu'une page dise qu'il a expiré ou demande son mot de
passe ; un jeton inconnu ne donne aucun lien.

Le mot de passe est vérifié en entier, quelle que soit sa longueur. Quand les réglages de son hachage ont changé, une
ouverture avec le bon mot de passe refait le hachage, si le magasin implémente `Contract\RenewsPasswordHash`.

Ralentissez les essais de mot de passe avant d'appeler `open()`, avec un limiteur de débit indexé par le lien et
l'adresse. Envoyez les en-têtes de `ResponseHeaders::HEADERS` avec chaque page qu'ouvre un lien : ils la gardent hors
des moteurs de recherche et des caches partagés, et empêchent le navigateur d'envoyer le jeton aux liens de la page.

Publier une ressource ne change rien de ce que lit la bibliothèque : un lien fait pour une ébauche l'ouvre encore une
fois qu'elle est en ligne.

## Branches et conteneurs

Un lien avec `includeDescendants` ouvre toute ressource dont les ancêtres, tels que les donne `Contract\Hierarchy`,
comprennent la ressource du lien. Une ressource au-dessus d'elle, ou à côté, donne `OutsideScope`.

`Contract\SharingPolicy` est interrogée sur la ressource demandée et sur chacun de ses ancêtres. Quand elle en refuse
une, le lien répond `SharingDisabled` ; une fois que le conteneur partage de nouveau, ses liens s'ouvrent de nouveau,
intacts.

## Visites et alertes

Seule une ouverture accordée avec un `Visitor` est comptée : n'en passez pas pour les images ou les fichiers d'une
page déjà comptée. L'empreinte est un HMAC du lien, de l'adresse et de l'agent utilisateur sous le sel du jour UTC ;
aucune des deux valeurs n'est gardée. `visits()` donne le total et la somme des visiteurs distincts de chaque jour :
un visiteur qui revient un autre jour compte de nouveau, car le sel qui les distinguerait n'existe plus.

Quand le total atteint `alertThreshold`, le lien consigne `alertedAt` et `Contract\ThresholdListener` est averti, une
fois. Un lien sans seuil n'est jamais signalé.

## Révoquer et lister

```php
$links->revoke('l-1', revokedBy: 'owner', now: $now);
$links->linksFor(new SharedResource('document', '42'));
$links->visits('l-1');
```

Un lien déjà révoqué garde sa première révocation. Une ouverture comptée au même moment ne l'efface pas, si le magasin
implémente `Contract\MarksShareLinks`. `linksFor()` liste les liens de la ressource dans tout état, pour la page qui les
gère, avec `visits()` à côté de chacun.
