<!-- phil-dev source-sha256=d60d7c0a7eefbd2da3af066fab2407969c558713344b9fa520deb5c1d8c09ad6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/bounce-parser` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- `Webhook\ProviderBounce` lit les événements que les ponts Mailer de Symfony 8.2.3 laissent maintenant passer :
  `soft_bounce` de Sweego et `activity.deferred` de MailerSend peuvent passer, alors qu'une bonne adresse était dite
  mauvaise, et `wasSuppressed()` connaît `activity.suppressed` de MailerSend.
- `Webhook\ProviderBounce` lit pourquoi MailerSend n'a pas envoyé, sa `suppression_reason` : un destinataire désabonné est
  `Unsubscribe` et un plaignant `Complaint`, alors que l'adresse était dite mauvaise. Une raison qu'il ne connaît pas
  reste définitive.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- `Webhook\ProviderBounce` lit, dans la charge du webhook d'un fournisseur, si un message rebondi ou abandonné dit que
  l'adresse est mauvaise : `ProviderVerdict` distingue un échec définitif d'un échec qui peut passer, d'une réponse
  automatique, d'une plainte et d'un désabonnement. Il connaît les quinze ponts Mailer de Symfony qui rapportent des
  rebonds.
- `Webhook\ProviderBounce::wasSuppressed()` dit que le fournisseur a gardé le message parce que l'adresse avait rebondi
  auparavant et figure sur sa propre liste.

### Sécurité

- Les lignes d'en-tête d'un message, les lignes et les parties d'un multipart et les groupes d'un état de livraison
  sont lus un à la fois, jusqu'à leurs limites : ils étaient d'abord tous mis dans un tableau, et un message de 1 Mo
  prenait 50 Mo de mémoire.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Mime\MimeParser`, `Mime\Part` et `Mime\Headers` : les champs d'en-tête dépliés, les mots encodés (RFC 2047) décodés
  sur demande, les types de média et leurs paramètres, les corps en base64 et en quoted-printable, les messages en
  plusieurs parties coupés à leurs frontières, `message/rfc822` et `message/global` lus comme le message qu'ils
  contiennent, les condensés ; ne lance jamais d'exception, et borné par `Limits` — les octets lus, la profondeur, les
  parties, les champs d'en-tête, le texte.
- `BounceParser` : les avis d'état de livraison, les rapports d'abus, les rebonds écrits en texte et les réponses
  automatiques, dans cet ordre, qui retourne un `BounceReport` avec son `ReportFormat`, son `BounceKind`, son
  `BounceAction`, ses `Recipient`, son `FeedbackReport`, son `OriginalMessage`, son étiquette VERP et la règle qui a
  décidé ; ne lance jamais d'exception et ne garde aucun état entre les appels.
- Les avis d'état de livraison (RFC 3464, RFC 6533) : l'adresse finale et l'adresse d'origine de chaque destinataire,
  la `DeliveryAction`, le statut, le diagnostic, le code SMTP de base, le serveur distant et la dernière tentative ; la
  pire sorte parmi les destinataires.
- `StatusCode` (RFC 3463) : `parse()`, `find()` dans un texte, la classe, le sujet et le détail,
  `isAboutTheMessage()` pour une boîte pleine, un message trop long ou un refus par politique, `describe()`.
- `Recipient::kindOfFailure()` : dur pour un échec permanent visant la boîte aux lettres, doux autrement, d'après le
  code de statut ou le code SMTP.
- Les rapports d'abus (RFC 5965, RFC 6591) : `FeedbackReport` avec chaque champ et `FeedbackType` ; une plainte ne
  désabonne que lorsque le `Contract\ReportAuthenticator` s'en porte garant, et va à l'examen autrement ; `not-spam`
  ignoré, `auth-failure` examiné.
- `Auth\AuthenticationResults`, qui se porte garant d'un rapport dont l'`Authentication-Results` (RFC 8601), écrit sous
  l'un des authserv-id de l'application, inscrit un succès DKIM pour un domaine de confiance, et
  `Auth\TrustEveryReport`.
- Les rebonds écrits en texte : de `MAILER-DAEMON` ou de `postmaster`, avec le chemin de retour nul ou un objet
  qu'écrivent de tels serveurs ; la première adresse du texte, son premier code de statut ou code SMTP, la sorte
  inconnue sans code.
- Les réponses automatiques (RFC 3834) : `Auto-Submitted` autre que `no`, `X-Autoreply`, `X-Autorespond`,
  `Precedence: auto_reply` ; le message auquel il est répondu, par son `In-Reply-To`.
- `OriginalMessage` : `messageId()`, `feedbackId()` et tout champ du message que renvoie un rapport, en entier ou sous
  forme d'en-têtes.
- `Verp` : les chemins de retour avec une étiquette, `encode()`, `encodeRecipient()`, `decode()` et
  `decodeRecipient()`, et les étiquettes signées, `encodeSigned()` et `decodeSigned()` avec un HMAC-SHA256 sous la clé
  de l'application ; lus des champs `Delivered-To`, `X-Original-To` et `Envelope-To` du rebond, jamais de `To`, ou des
  `envelopeFields` donnés à `BounceParser`.
- `Rule\Rule`, `Rule\Rules`, `Rule\Field` et `Rule\RuleScope` : des règles sur une expression régulière ou un texte,
  sur l'objet, l'expéditeur, le texte, les diagnostics ou un champ nommé, chacune avec sa sorte et son action, essayées
  dans leur ordre sur les messages non reconnus ou sur chaque message ; placées à la fin, avant ou après une règle
  nommée.
- `BounceAction::for()`, l'action de chaque `BounceKind`.
- `Exception\BounceParserException`, implémentée par `InvalidLimits`, `InvalidRule` et `InvalidVerp`.
- La cible de fuzz `bounce-parser`, avec ses germes.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
