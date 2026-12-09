<!-- phil-dev source-sha256=b274707994147eee26fba8ca000f0504469855b3970737ffacdf27706707ae72 -->
# Confirmer une action

Une confirmation prend deux requêtes, la deuxième étant la réponse du navigateur, et l'action se fait dans une
troisième ou avec la deuxième.

## L'action

Une `SensitiveAction` nomme ce qui va se faire, avec les paramètres qui en font cette action et pas une autre :

```php
use Phil\WebauthnStepUp\SensitiveAction;

$delete = new SensitiveAction('site.delete', ['site' => 42]);                 // one confirmation for each use
$email = new SensitiveAction('account.email', ['address' => $newAddress], 300); // good for five minutes
```

Le nom compte 1 à 128 caractères parmi les minuscules, les chiffres, les points, les tirets et les soulignés. Les
paramètres associent des noms à des valeurs scalaires ou à null ; un nom fait seulement de chiffres est refusé, PHP en
faisant une clé entière. Leur ordre ne compte pas : le condensé les trie. Le troisième argument, `maxAge`, est le
nombre de secondes pendant lesquelles une confirmation reste bonne, jusqu'à un jour ; `0`, la valeur par défaut,
demande une confirmation à chaque fois.

## Les options

```php
$options = $stepUp->options($user, $delete);

return new JsonResponse($options);
```

`options()` donne les options de `navigator.credentials.get()` : un défi fait de 16 octets aléatoires et du condensé
de l'action, l'identifiant de partie de confiance, le délai, les clés d'accès de la personne, et
`userVerification: "required"`. Il garde le défi pour cette personne et cette action. Une personne sans clé d'accès
reçoit `Exception\NoPasskey` : l'application offre son propre repli, comme le mot de passe, ou lui demande d'abord
d'ajouter une clé d'accès.

## Le côté navigateur

```js
const options = await (await fetch('/confirm/site-delete/42/options', { method: 'POST' })).json();
const credential = await navigator.credentials.get({
    publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options),
});
await fetch('/confirm/site-delete/42', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(credential.toJSON()),
});
```

`parseRequestOptionsFromJSON()` et `toJSON()` font partie de WebAuthn niveau 3 et de tous les navigateurs actuels.

## La réponse

```php
use Phil\WebauthnStepUp\Exception\Refused;

try {
    $confirmation = $stepUp->confirm($user, $delete, $request->getContent());
} catch (Refused $refused) {
    return new JsonResponse(['error' => $refused->reason], 403);   // step_up.refused or step_up.expired
}
```

`confirm()` vérifie la réponse, inscrit l'usage de la clé d'accès par `CredentialSource::recordUse()`, garde une
`Confirmation` et la rend. Le défi est consommé par la première réponse, qu'elle tienne ou non. L'application lit le
corps de la requête avec une borne à elle ; le paquet refuse de toute façon une réponse de plus de 16 Kio.

`Refused::$reason` est une clé de traduction : `step_up.expired` quand le défi a servi, n'a jamais été émis ou est
plus vieux que le délai, pour que la page propose de recommencer ; `step_up.refused` pour toute réponse qui ne se
vérifie pas, quelle qu'en soit la raison. Le message de l'exception dit ce qui a échoué, pour les journaux, jamais pour
la page.

## Agir

Une action avec une fraîcheur interroge `isConfirmed()`, aussi souvent qu'elle veut, jusqu'à ce que la confirmation
soit plus vieille que `maxAge` :

```php
if (!$stepUp->isConfirmed($user, $email)) {
    // Ask for a confirmation first.
}
```

Une action confirmée à chaque fois appelle `spend()` comme garde, juste avant d'agir. `spend()` dit si une
confirmation fraîche était là et la retire, pour qu'une confirmation ne serve jamais deux fois ; une confirmation
jamais consommée tombe après `SensitiveAction::ONCE_WINDOW`, deux minutes.

```php
if (!$stepUp->spend($user, $delete)) {
    throw $this->createAccessDeniedException();
}

$sites->delete(42);
```
