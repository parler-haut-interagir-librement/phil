<!-- phil-dev source-sha256=cef16c3de2c1d81253724ddf319030306c09be775189f7b7498bce3e97199da2 -->
# Agir pour quelqu'un d'autre

Un fournisseur peut laisser quelqu'un se connecter au nom d'un utilisateur : un agent de soutien, un parent, un
assistant. Le jeton d'identité porte alors sur l'utilisateur, et sa revendication `act`
([RFC 8693, section 4.1](https://www.rfc-editor.org/rfc/rfc8693#section-4.1)) nomme qui agit.

## Refusé par défaut

Une connexion avec une revendication `act` échoue, et aboutit à `paths.failure`. Le compte n'est pas touché : le
`UserProvisioner` n'est pas appelé. Le refus est journalisé comme avertissement, avec le sujet, l'acteur et l'émetteur
de l'acteur.

La revendication est lue dans le jeton d'identité, et dans la réponse du point d'accès UserInfo avec
`claims_source: userinfo`.

## L'accepter

```yaml
phil_identity_client:
    delegation:
        enabled: true
```

L'utilisateur est connecté comme d'habitude, et trois endroits disent qui agit :

| Où | Quoi |
|---|---|
| Le journal | Un avis avec `subject`, `actor` et `actor_issuer`, nul quand le fournisseur ne donne pas d'émetteur |
| `UserSignedIn::$actor` | Le sujet de l'acteur, nul quand l'utilisateur agit pour lui-même |
| Le jeton de sécurité | Les attributs `phil_identity_client_actor` et `phil_identity_client_actor_issuer`, aussi longtemps que la session |

Lisez l'attribut pour afficher un bandeau, ou pour refuser ce que seul l'utilisateur peut faire :

```php
$actor = $token->hasAttribute('phil_identity_client_actor') ? $token->getAttribute('phil_identity_client_actor') : null;
```

Une personne qui agit pour un utilisateur a tous les droits de cet utilisateur dans l'application : le bundle n'en
retire aucun.

Une revendication `act` qui ne nomme personne, sans `sub` de 1 à 255 octets, reste refusée : le journal ne pourrait pas
dire qui a agi. Dans des revendications imbriquées, l'acteur extérieur est celui qui agit ; les autres ont agi avant, et
sont ignorés.

## Pendant la session

- Avec `refresh.enabled`, un jeton d'identité renouvelé qui nomme un autre acteur que celui qui s'est connecté met fin à
  la session. Un jeton sans la revendication ne change rien.
- Une fois `delegation.enabled` désactivé de nouveau, les sessions où quelqu'un agit pour l'utilisateur prennent fin à
  leur prochaine requête.

Les deux émettent `LocalSessionEnded` avec la raison `DelegationRefused`. Une session ouverte avant la version 0.5 ne
sait pas que quelqu'un y agit, et vit jusqu'au [plafond de session](logout.md).

SAML n'a pas de telle revendication : ce réglage ne concerne que les connexions OpenID Connect.
