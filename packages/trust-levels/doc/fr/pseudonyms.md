<!-- phil-dev source-sha256=592896dd5b40978c856bf973d707681c13fe7dd9b81226578d3731cafc34f165 -->
# Pseudonymes

Un membre dont le niveau ouvre le privilège `pseudonym` peut contribuer sous un pseudonyme — pour poser une question
dans un cours sans être reconnu, pour parler dans un groupe de soutien —, et la modération sait toujours qui c'est.

```php
$pseudonym = $pseudonyms->mask('member-7', 'course:intro-php');
$pseudonym->handle; // "p-3f9a…", shown instead of the member's name
```

## L'identifiant

L'identifiant est `p-` suivi de 20 chiffres hexadécimaux du HMAC-SHA-256 du contexte et du membre, sous la clé :

- le même dans un contexte à chaque appel, pour qu'une conversation reste lisible ;
- sans lien d'un contexte à l'autre, pour que deux cours ne puissent pas relier leurs pseudonymes ;
- impossible à remonter jusqu'au membre sans la clé.

Un contexte compte de 1 à 100 lettres, chiffres, `.`, `_`, `:`, `/` ou `-` — `course:intro-php`, `forum/42`. La clé
fait au moins 32 octets et se lit dans le coffre des secrets ; la changer change chaque identifiant.

`mask()` lève `PrivilegeMissing` quand le niveau du membre n'ouvre pas le privilège ; un membre qui perd le niveau garde
les pseudonymes déjà consignés, et n'en porte aucun nouveau. Un autre nom de privilège se donne comme dernier argument de
`Pseudonyms`.

## La modération tenue au courant

La première fois qu'un membre porte un identifiant dans un contexte, le dépôt de données consigne qui, et le répartiteur
reçoit un `PseudonymAssumed` pour le journal de la modération. Un modérateur lève un identifiant avec une raison :

```php
$member = $pseudonyms->unmask($handle, 'course:intro-php', 'moderator-2', 'Threats in a reply');
```

Chaque appel distribue un `PseudonymUnmasked` avec le modérateur et la raison, pour le journal d'audit, et retourne le
membre. Un identifiant inconnu dans ce contexte lève `UnknownPseudonym` ; une chaîne qui n'est pas un identifiant n'est
jamais cherchée.

Les enregistrements sont gardés par une implémentation de `Contract\PseudonymStoreInterface`, qui ne remplace jamais le
premier enregistrement d'un identifiant ; `InMemoryPseudonymStore` sert les tests et les scripts.
