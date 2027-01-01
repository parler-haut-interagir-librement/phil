<!-- phil-dev source-sha256=64d5559b3326a3e2a391f75ff499a9f45fa0614c3055df9332c103063b2f4181 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/contact-form-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

**À faire à la mise à niveau** : une case de consentement écrite à la main, avec `value="1"`, est refusée : rendez-la
avec le formulaire. Voir [Demander un consentement](doc/fr/page.md#demander-un-consentement).

### Sécurité

- La preuve d'un consentement cite le texte que la page a montré. Elle prenait le texte et la version en vigueur à
  l'envoi : changés entre-temps, la preuve citait un texte que le visiteur n'avait jamais lu. La case envoie maintenant
  l'empreinte de son texte ; si elle diffère, la page répond `422`, garde le message, vide la case et montre le nouveau
  texte. Une page ouverte avant le déploiement redemande le consentement une fois.
- Le journal d'un message refusé porte la classe et le code de l'échec, et non plus le texte du serveur de courriel, qui
  peut citer l'adresse du visiteur et celle du site. Les lignes déjà écrites ne sont pas nettoyées. Une alerte qui lit
  `reason` dans le contexte lit maintenant `error` et `code`.

### Corrigé

- Un second message refusé depuis la page qui remercie du premier n'affiche plus le merci à côté de l'erreur.
- Un objet `0` est aussi dans le corps du courriel, et non plus seulement dans son en-tête.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- Le formulaire demande un consentement quand `consent.text` en donne le texte, dans une case à part, jamais cochée
  d'avance ni obligatoire ; le courriel en porte la preuve : le texte montré, la version du formulaire, la page et la
  date. Voir [Demander un consentement](doc/fr/page.md#demander-un-consentement).

### Modifié

- Exige `psr/clock` et `symfony/translation-contracts`.

### Corrigé

- Le jeton CSRF du formulaire est sans état, sous son propre identifiant `phil_contact_form` : il retombait sur la
  session, quelle que soit la configuration de l'application, si bien que la page ouvrait une session. La
  documentation énumère les pièges de cette protection, et dit pourquoi la page reste hors des caches HTTP.

## 0.2.4-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/spam-protection-bundle` 0.4.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.3-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/spam-protection-bundle` 0.4, la version mineure publiée le 2026-12-11, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/spam-protection` 0.2, la version mineure publiée le 2026-12-08, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation`, `symfony/mailer`, `symfony/mime` et `symfony/validator` en 8.2.2 :
  les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ;
  `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et
  `CVE-2026-149608` ; `symfony/validator` `CVE-2026-151738` (élevé).
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/spam-protection-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.1-alpha - 2026-12-08

### Sécurité

- L'expéditeur `sender` et chacun des destinataires `recipients` de la configuration sont vérifiés par
  `phil/email-address` plutôt que par le `FILTER_VALIDATE_EMAIL` de PHP, comme dans les autres paquets PHIL : une
  adresse dont le domaine est dans une autre écriture, `contact@exemple.québec`, est acceptée ; une partie entre
  guillemets avant le @, une adresse IP pour domaine et une espace autour de l'adresse sont refusées. Exige
  `phil/email-address` 0.1.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- La page de contact répond à un transport de Mailer qui a dépassé la limite de son propre `rate_limiter` comme au refus
  du transport : `503` avec le formulaire toujours rempli, plus un `Retry-After` du nombre de secondes jusqu'à ce que le
  limiteur permette un autre message ; elle journalise un avertissement, jamais le message. Voir
  [La page](doc/fr/page.md).

### Modifié

- `sender` est facultatif : sans lui, un message prend l'en-tête `From` global du Mailer,
  `framework.mailer.headers.From`, pour que le site nomme son expéditeur une seule fois. `GlobalSenderPass` fait échouer
  la construction du conteneur sans l'un ni l'autre. `ContactMailer` prend un expéditeur `?string`.

### Sécurité

- Exige `phil/spam-protection-bundle` 0.3.2-alpha, qui garde le nonce d'un jeton hors de ses clés de verrou et de cache
  et dérive par HKDF la clé des comptes par client, et n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.2-alpha - 2026-11-24

### Modifié

- `ContactMailer` prend un `TransportInterface` de Mailer, le service `mailer.transports`, au lieu de `MailerInterface`.
- `symfony/messenger` est dans `require-dev`, pour le test qui achemine `SendEmailMessage` vers un transport asynchrone.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `phil/spam-protection-bundle` 0.3).

### Corrigé

- `phil/spam-protection-bundle` 0.3 est accepté à côté de 0.1 et 0.2 : le paquet ne s'installait pas à côté de la
  version publiée le 2026-11-20.

### Sécurité

- Un message de contact ne passe plus par `MailerInterface`, qui mettait un `SendEmailMessage` sur le bus quand
  l'application l'acheminait : le courriel non rendu, avec le nom, l'adresse et le message du visiteur dans son
  contexte, gardé par le transport de Messenger et son transport d'échec. Le courriel est rendu et envoyé dans la
  requête, par les transports de Mailer, et un refus du transport atteint la page aussitôt.

## 0.1.1-alpha - 2026-11-17

### Modifié

- Il accepte `phil/spam-protection-bundle` 0.2 à côté de 0.1.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `ContactMessage`, qui vérifie l'adresse courriel selon la RFC 5322 sans avertissements, si bien qu'une adresse que
  Symfony Mime refuse dans `Reply-To`, comme `a..b@example.com`, est un champ erroné répondu par une `422` ;
  `Recipients` et `ConfiguredRecipients` ; `ContactFormType`, `ContactMailer`, `ContactFormController` ;
  `config/routes.php`.
- `PhilContactFormBundle`, alias d'extension `phil_contact_form`, avec les clés `sender`, `recipients`, `subject_prefix`
  et `template`.
- Les gabarits de la page et du courriel ; les libellés en anglais et en français, dans `translations/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `doc/mailing.md` dit qu'avec un transport
  asynchrone de Messenger un échec ressort dans le worker plutôt que sur la page `503`, et que les messages en file
  contiennent des renseignements personnels qui demandent une règle de conservation.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
