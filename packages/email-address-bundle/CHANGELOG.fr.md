<!-- phil-dev source-sha256=fb2defac77d760e5bc69b96c76f5a590b343a7dae9e51b0dbaf82257a4008177 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/email-address-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- `CacheBounceHistoryRepository` compte les rebonds temporaires jusqu'à la fin de la fenêtre : le cache les oubliait à
  sa dernière seconde, et jusqu'à trois jours trop tôt avec une fenêtre de 31 jours ou plus.
- Sans JavaScript, la suggestion ou l'avertissement d'`EmailAddressType` paraît aussi sur un champ qui a un texte
  d'aide, devant lui : il était omis.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- `bounces.lock_factory`, la fabrique de verrous sous laquelle l'historique des rebonds est lu et écrit :
  `lock.factory` quand l'application l'a, par défaut ; `null` pour aucune.

### Modifié

- **Rupture.** `BounceHistoryRepository` gagne `release()`, qui rend une revendication, et `recordSoftBounce()` reçoit la
  clé de l'avis en deuxième argument, pour qu'un avis consigné deux fois ne compte qu'une fois. Votre propre
  implémentation ajoute les deux. Les rebonds temporaires déjà dans le pool de cache comptent toujours.
- Exige `phil/bounce-parser` 0.2, qui lit le type du rebond d'un fournisseur.
- `BounceNotice::key()` nomme aussi le genre de l'avis : un avis décidé avant la mise à niveau et reçu de nouveau après
  elle est décidé une fois de plus.

### Corrigé

- Deux workers qui reçoivent des rebonds en même temps ne décident plus tous deux le même avis et ne perdent plus de
  rebond temporaire : `CacheBounceHistoryRepository` lit et écrit chaque entrée sous un verrou, quand l'application a
  `symfony/lock`. Donnez aux workers de plusieurs serveurs un magasin de verrous partagé.
- Une décision de rebond n'est plus perdue quand un écouteur de `BounceDecided` échoue : l'avis restait marqué comme
  décidé, sa réception suivante donnait `Duplicate`, et l'adresse n'était jamais suspendue. L'avis est maintenant décidé
  et annoncé de nouveau quand il revient, et son rebond temporaire compte une seule fois. Un écouteur peut donc voir une
  décision deux fois : il la reconnaît par `$event->notice->key()`.
- `MaildirBounceMailbox` ne charge plus les noms d'un dossier `new/` entier pour en lire les premiers messages : il ne
  garde que les noms des plus anciens, autant que la limite. Une boîte inondée de rebonds ne remplit plus la mémoire de
  la commande qui la lit. Un message illisible ne compte plus dans la limite.
- Un événement `bounce` ou `dropped` du webhook d'un fournisseur ne suspend l'adresse que si l'échec est définitif ou
  d'un type inconnu : une boîte pleine, un message refusé pour son contenu ou la réputation de l'expéditeur sont des
  rebonds temporaires, et une réponse automatique ne donne aucun avis. Une personne que le fournisseur tient pour
  désabonnée, le code 606 de Mailgun, demande à partir et son adresse n'est plus suspendue. Les quinze ponts Mailer qui
  rapportent des rebonds sont testés par leurs convertisseurs. Voir
  [Le webhook d'un fournisseur](doc/fr/bounces.md#le-webhook-dun-fournisseur).
- Un échec définitif, ou une plainte, qui suit un retard du même message est décidé : quand le fournisseur nomme les
  deux d'après le message, le second passait pour un doublon.

## 0.1.3-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/form` et `symfony/routing` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution
  quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/validator`
  `CVE-2026-151738` (élevé).
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-11-25

Les empreintes d'adresse changent à la mise à jour ; une empreinte stockée avant elle ne
correspond plus à son adresse : recalculez donc celles que garde une application.

### Sécurité

- Les empreintes d'adresse étaient le HMAC sous `fingerprint_key` lui-même, `%kernel.secret%` par défaut, avec lequel
  d'autres bundles calculaient leurs propres hachages de la même adresse, de sorte que deux enregistrements
  pseudonymes se joignaient sur elle. `EmailAddresses` dérive la clé de `AddressFingerprint` par HKDF-SHA256 sous
  `phil_email_address.fingerprint` (`EmailAddresses::FINGERPRINT_USAGE`).

## 0.1.0-alpha - 2026-11-24

### Ajouté

- Le bundle `PhilEmailAddressBundle` et sa configuration `phil_email_address` : la politique, les sites et les listes,
  le DNS, les suggestions et les rebonds.
- La contrainte `DeliverableEmailAddress` de `phil/email-address` sur le conteneur : les listes de la bibliothèque, les
  domaines jetables configurés, le résolveur configuré derrière un cache, et le suggesteur configuré.
- `EmailPolicy` et `EmailPolicies` : la politique du bundle, du site courant (`CurrentSite`) et d'une liste,
  superposées ; `UnknownEmailList` pour une liste que la configuration ne contient pas.
- La contrainte `AcceptedEmailAddress`, vérifiée par `DeliverableEmailAddress` avec la politique en vigueur.
- `EmailAddresses` : la forme normalisée, la comparaison de deux adresses, l'empreinte à clé `AddressFingerprint`, et
  les adresses de rôle, signalées par un avertissement et acceptées.
- `EmailAddressType` : la contrainte, le contrôleur Stimulus, et la suggestion ou l'avertissement de rôle comme aide du
  champ une fois le formulaire soumis.
- La route `phil_email_address_domains` et `EmailDomainsController` : les domaines connus, les fautes de domaine de
  premier niveau et les adresses de rôle en JSON, public, gardé un jour, avec un ETag.
- Le contrôleur Stimulus `phil--email-address-bundle--email-address` : la suggestion avec un bouton qui la retient,
  l'avertissement de rôle, dans une région active ; les listes lues une fois par page.
- `CachedMailDomainResolver`, qui garde les réponses d'un résolveur dans un pool de cache.
- `BounceRules` : un rebond dur suspend, les rebonds doux comptent jusqu'à un seuil dans une fenêtre glissante, une
  plainte authentifiée désabonne, une plainte dont aucun authentificateur ne se porte garant va à l'examen, le même
  avis est décidé une seule fois ; chaque décision répartie comme `BounceDecided`.
- `BounceNotice`, `NoticeKind`, `NoticeSource`, `BounceDecision`, et `BounceNotices`, qui lit les rapports de
  l'analyseur de rebonds, le chemin de retour signé et les événements d'un webhook.
- `BounceHistoryRepository`, avec `CacheBounceHistoryRepository` et `InMemoryBounceHistoryRepository`.
- `MailerEventConsumer`, qui consomme les événements du mailer du webhook d'un fournisseur par RemoteEvent.
- `BounceIngestor` et la commande `phil:email-address:read-bounce`, pour un message brut tiré d'un fichier ou de
  l'entrée standard.
- Le port `BounceMailbox`, `MaildirBounceMailbox`, `MailboxPoller` et la commande `phil:email-address:poll-mailbox`.
- `BounceDecidedMessage` et `ForwardBounceDecision`, qui transmettent chaque décision par Messenger sans l'adresse.
- Les messages du validateur de `DeliverableEmailAddress` en français, et les messages du champ en anglais et en
  français.
- La recette Flex, dans `recipe/0.1`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
