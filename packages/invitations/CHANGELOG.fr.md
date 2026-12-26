<!-- phil-dev source-sha256=ae370e2aa8f9123c0656d9ba25ebfb2a4e4576ad28de59d49804561f899f2bc0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/invitations` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Accepte `phil/access-links` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- La documentation applique les droits dans la transaction d'`accept()`, pour qu'une adhésion qui échoue ne laisse pas une
  acceptation qui n'a rien donné, et dit comment en rattraper une.

### Sécurité

- `Invitations::resend()` refuse une invitation personnelle dont l'adresse en tient une autre dans la même portée, en
  attente ou acceptée, par `AlreadyInvited`, et une expirée au-delà de `maxPending`, par `QuotaExceeded`. Une invitation
  expirée renvoyée donnait un second droit, plus large, à qui en avait accepté une autre, et dépassait la limite des
  invitations en attente.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.0-alpha - 2026-12-16

### Modifié

- `Contract\InvitationStoreInterface::accept()` et `decline()` prennent les empreintes par lesquelles le lien a été
  trouvé, après l'identifiant de l'invitation ; un magasin de l'application les ajoute à la condition de son écriture.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Un lien renvoyé n'accepte plus et ne décline plus : `accept()` et `decline()` trouvaient l'invitation par son lien,
  puis écrivaient par son seul identifiant, si bien qu'une requête qui tenait l'ancien lien, fuité ou transféré,
  pouvait encore prendre une place ou décliner l'invitation après que `resend()` l'avait remplacé. Les deux magasins
  n'écrivent plus que là où l'invitation a encore ce lien, dans le même `UPDATE` conditionnel que les autres
  conditions, et un membre qui a accepté ne se le fait redire que par le lien courant.
- Exige `phil/access-links` 0.2.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `Invitations` : invitations personnelles à une adresse courriel, gardée seulement par son condensé à clé, une seule en
  attente par adresse et par portée ; liens partagés acceptés par 1 à 10 000 personnes, depuis 1 à 16 domaines de
  courriel permis quand certains sont donnés ; liens faits de jetons de `phil/access-links`, condensés sous ses clés
  ordonnées ; ouverture sans effet ; acceptation une fois par personne avec la même adresse vérifiée ou un domaine
  permis, les droits rendus ; refus, renvoi avec un lien et une validité neufs, révocation ; `sentBy()`,
  `acceptances()`, `remainingFor()` et `purge()`.
- `InvitationPolicy` : sept jours de validité et quatre-vingt-dix au plus, vingt invitations en attente et cinquante
  créées par jour pour chaque personne qui invite, trois renvois, cinquante usages pour un lien partagé, chaque limite
  configurable.
- `Invitation`, `InvitationKind`, `InvitationStatus`, `Grant`, `IssuedInvitation`, cachée des dumps et jamais
  sérialisée, `OpenedInvitation`, `Acceptor`, `Acceptance`, `AcceptedInvitation`, `AcceptOutcome` et `Refusal`.
- `EmailAddress`, lue strictement, domaines internationalisés en Punycode par `phil/url` ; `AddressHasher` et
  `Identifier`.
- `Contract\InvitationStoreInterface`, `InMemoryInvitationStore` et `Dbal\DbalInvitationStore`, deux tables aux
  écritures conditionnelles, l'acceptation et son usage dans une même transaction.
- `Exception\InvitationsExceptionInterface`, `InvalidInvitation`, `AlreadyInvited`, `QuotaExceeded`,
  `AcceptanceRefused` et `UnknownInvitation`.
- La cible de fuzz `email-address` et le banc `InvitationsBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
