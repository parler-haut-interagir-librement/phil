<!-- phil-dev source-sha256=3370190a0210442e1ff3e4de2bda98f5c306c95622414e15cc60fc54ed4e6169 -->
# Demandes sur les renseignements personnels

Quand `phil/privacy-bundle` est installé, le bundle répond à ses demandes d'accès et d'effacement, comme la Loi 25 du
Québec l'exige d'une entreprise qui garde des renseignements personnels : `Infrastructure\Privacy\AbandonedCartPrivacy`
est enregistré comme module `abandoned_cart`, avec les étiquettes `phil_privacy.exporter` et `phil_privacy.eraser`.
Mettez `privacy: false` pour le laisser de côté.

## Qui est la personne

Le paquet garde ses enregistrements par adresse courriel, et une demande désigne une personne par un identifiant opaque.
Le port `Application\Port\SubjectAddresses` passe de l'un à l'autre :

| Méthode | Contrat |
|---|---|
| `addressesOf(string $subject): list<EmailAddress>` | Les adresses sous lesquelles la personne est connue ici, aucune quand l'identifiant ne désigne personne |

Par défaut, `Infrastructure\Privacy\SubjectIsAddress` lit l'identifiant comme l'adresse elle-même, comme
`phil/privacy-bundle` désigne une personne qui a écrit sans compte. Une application dont les comptes ont leurs propres
identifiants fait pointer le port vers un service qui donne les adresses du compte, y compris chaque adresse que le
client a vérifiée :

```yaml
# config/services.yaml
services:
    Phil\AbandonedCartBundle\Application\Port\SubjectAddresses: '@App\Customer\CustomerAddresses'
```

## L'exportation

Pour chaque adresse de la personne, la section `abandoned_cart` énumère :

| Clé | Contient |
|---|---|
| `consents` | Chaque changement de consentement, le plus ancien d'abord : `address`, `choice` (`given` ou `withdrawn`), `at`, `source` et le `wording` que le client a accepté |
| `carts` | Chaque panier surveillé, par numéro de commande : `order`, `address`, `language`, `last_activity_at`, `reminded_at`, `reopen_link_until`, `unsubscribe_link_until`, `end` et `ended_at` |

Les dates sont en ISO 8601 avec leur décalage. Les hachés des liens sont laissés de côté : ils n'identifient personne et
ne serviraient à personne. Une personne dont rien n'est gardé ici reçoit une section vide.

## L'effacement

L'effacement supprime les paniers surveillés de chaque adresse de la personne, déclarés `Deleted`, et retire un
consentement qui tient encore, consigné comme `ConsentSource::Erasure` : l'adresse n'est plus jamais rappelée.
L'historique des consentements est déclaré `Survives`. La LCAP fait porter à l'expéditeur la preuve du consentement de
chaque message envoyé (art. 13), et une poursuite peut être intentée pendant trois ans : l'historique est gardé tout ce
temps après son retrait, comme la Loi 25 le permet de ce qu'une obligation légale exige. Relancer l'effacement n'ajoute
rien et rapporte la même chose, comme `phil/privacy-bundle` l'exige de chaque effaceur.

`AbandonedCarts::purgeConsents()`, que lance `phil:abandoned-cart:purge`, efface les historiques dont le dernier
enregistrement est un retrait plus ancien que `consent_proof_years`, 3 par défaut et 10 au plus, celui d'un effacement
comme tout autre. Un historique dont le consentement tient encore est gardé : c'est la preuve des rappels à venir.

Un panier que l'application surveille de nouveau après l'effacement n'est pas gardé : son adresse n'a plus de
consentement.
