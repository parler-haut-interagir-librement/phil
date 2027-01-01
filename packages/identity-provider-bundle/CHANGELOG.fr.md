<!-- phil-dev source-sha256=90a859b2b037b579ef4bacd627f5d3d177b99493149a4768c5b67040126df29e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.10.0-alpha.

**À la mise à niveau** : avec le fournisseur OpenID Connect et son stockage Doctrine, exécutez la migration que le
prochain `doctrine:migrations:diff` écrit, qui agrandit deux colonnes et garde chaque ligne. Voir
[Mise à niveau depuis 0.9.1](doc/fr/installation.md#mise-à-niveau-depuis-091).

### Sécurité

- Les codes de récupération ont pour clé le secret du site. Leur clé était dérivée pendant la construction du conteneur,
  du texte `%kernel.secret%` ou du repère d'une variable d'environnement : par défaut la même clé, connue, sur tous les
  sites, sous laquelle les codes pouvaient être cherchés dans une copie de la table, et une clé qui pouvait changer à un
  déploiement. **Les codes faits sous une telle clé ne marchent plus** : demandez-en de nouveaux, voir
  [Mise à niveau depuis 0.9.1](doc/fr/installation.md#mise-à-niveau-depuis-091). Ceux d'un site dont `secret` est écrit
  en clair dans la configuration marchent encore.
- L'accès d'une application dont l'identifiant a un point peut être retiré : la route le refusait, et la page des
  sessions tombait en erreur là où le routeur vérifie strictement les contraintes.

### Ajouté

- L'événement `identity.account.renamed`, `IdentityEventType::AccountRenamed`, quand le nom d'un compte en devient un
  autre : une application qui copie le nom lit le nouveau dans le compte. Il ne porte que le compte, et paraît à la page
  de l'activité récente ; un `match` sur les types doit prévoir ce cas.
- `previous_secrets` : les secrets que `secret` a remplacés ouvrent encore les liens envoyés et les codes de
  récupération faits sous eux, et ne signent rien, si bien que le secret peut changer sans rien perdre. Voir
  [Changer le secret](doc/fr/configuration.md#changer-le-secret).

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- Un client peut envoyer un `nonce` d'au plus 2048 octets, comme la demande d'autorisation le permet, et enregistrer une
  ressource d'au plus 2048 caractères. Au-delà de 255 caractères, la base refusait le code ou le jeton, ou MySQL coupait
  la valeur hors de son mode strict : le jeton d'identité ne répondait alors plus à la demande du client.

## 0.9.1-alpha - 2026-12-29

### Sécurité

- Exige `phil/webauthn` 0.2 : une clé d'accès qui se dit sauvegardée sans pouvoir l'être est refusée, à l'enregistrement
  et à la connexion, de même qu'une réponse avec un `topOrigin`, le signe d'un cadre d'une autre origine.
- Une connexion est refusée quand la possibilité d'être sauvegardée de la clé d'accès n'est plus celle notée à son
  enregistrement. `RelyingParty::verifyAssertion()` la reçoit, en dernier et facultatif.

### Corrigé

- Une personne qui n'a pas donné son deuxième facteur se déconnecte par la déconnexion que demande un client OpenID
  Connect : la deuxième étape l'envoyait plutôt au défi. `phil_identity_provider_oidc_end_session` rejoint les routes qui
  restent ouvertes.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- Les dépendances de développement prennent `phil/webauthn-fixtures` 0.2, la version mineure publiée avec lui, et aucune
  plus ancienne.

## 0.9.0-alpha - 2026-12-26

### Ajouté

- `phil:identity-provider:seal-signing-keys`, avec la source `database` : chiffre sous `secrets.kms_key` les clés de
  signature qu'une version antérieure gardait en clair. À lancer une fois après la mise à jour.
- `GET /account/identities/link/{provider}`, la page qui demande de confirmer la liaison d'une identité fédérée, où la
  personne revient après une preuve récente ; la page des identités liées y mène.
- La recette Flex dans `recipe/0.9` : celle de la 0.3 sans `secrets.allow_plaintext_secrets`, qui arrêtait
  l'environnement de test. Un site installé avec une recette d'avant retire lui-même la ligne : voir la
  [mise à niveau](doc/fr/installation.md#mise-à-niveau-depuis-08).
- `SignInMethods`, qui retire ensemble les clés d'accès, les seconds facteurs, les identités liées, les autres adresses
  et les consentements d'un compte, et l'événement `identity.account.unproven_methods_removed`. `countOf()` les compte.
- `totp.lockout`, l'attente après des codes faux à la deuxième étape, avec `CodeAttempts`, le courriel `codes_locked` et
  les événements `identity.second_factor.failed` et `identity.second_factor.locked`.
- `AccountUser::getSessionGeneration()`, sur laquelle le pare-feu signe ses cookies « se souvenir de moi » : voir
  [Se souvenir de moi](doc/fr/sessions.md#se-souvenir-de-moi).
- `Oidc\GrantRevocation`, qui révoque ce qu'un compte a accordé, à un client ou à tous.

### Modifié

- **Rupture.** `ExternalProvider::start()` rend un `ExternalStart`, la réponse et le `state` qu'elle porte, et le port
  gagne `state()`, celui que le retour rapporte ; `LinkIntents::remember()` et `take()` le prennent.
- **Rupture.** `secrets.allow_plaintext_secrets` et `PlainSecretCipher` disparaissent. `SecretCipher` n'est enregistré
  qu'avec `secrets.kms_key`, et `SigningKeys` qu'avec la source `database`. Avec la source `file` ou `service`, le
  module `oidc` démarre sans `secrets.kms_key`.
- **Rupture.** Les liens qui confirment un changement d'adresse envoyés avant la mise à niveau cessent de fonctionner :
  la personne redemande le changement.
- **Rupture.** Une réinitialisation du mot de passe qui vérifie l'adresse pour la première fois retire les clés d'accès,
  l'application d'authentification, les codes de récupération, les identités liées, le numéro de téléphone, les autres
  adresses et les consentements ajoutés avant ; la page le dit. Un compte dont l'adresse était déjà vérifiée les garde,
  et la page les liste.
- **Rupture.** `AccountMailer` gagne `sendEmailChangeRequested()` et `sendCodesLocked()` ; `GrantRepository` gagne
  `exchangedFor()`, `isTokenRevoked()` et `grantedBy()` ; `AccountSessionRepository::purge()` garde les sessions fermées
  depuis la date donnée. `OneTimeCodeAuthenticator` prend `CodeAttempts` en troisième.
- **Rupture.** Le compte gagne `failed_codes`, `codes_locked_until` et `session_generation`, et le jeton `parent_id` :
  une migration à lancer, voir la [mise à niveau](doc/fr/installation.md#mise-à-niveau-depuis-08).
- **Rupture.** `Authorization::issueCode()` répond `access_denied` pour un compte qui a une application
  d'authentification et dont la session n'a prouvé aucun second facteur.
- Un nom qui contient un caractère de contrôle ou un saut de ligne est refusé avec `name.invalid`.
- Les dépendances de développement acceptent `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.3.3.
- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- La purge retirait une session dès sa fermeture, si bien que son appareil paraissait nouveau, et risqué, à la connexion
  suivante.

- `audit: auto` et `activity.log: auto` trouvent `phil/audit-bundle` quel que soit l'ordre d'enregistrement des deux
  bundles : aucun événement des comptes n'atteignait sa piste, et la page `/account/activity` restait éteinte. Les deux
  s'allument avec la mise à niveau là où ce bundle a un `serializer` : voir
  [Mise à niveau depuis 0.8](doc/installation.md#mise-à-niveau-depuis-08).

### Sécurité

- Exige `phil/passwords` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Les codes faux de la deuxième étape sont comptés sur le compte : ils l'étaient sur la session, si bien que qui
  connaissait le mot de passe pouvait deviner sans fin en se reconnectant tous les quatre codes.
- Un cookie « se souvenir de moi » ou HTTP Basic ouvrait la page demandée, et le fournisseur OpenID Connect avec elle,
  sans la deuxième étape d'un compte qui a une application d'authentification.
- Une session fermée depuis un autre appareil revenait par son cookie « se souvenir de moi ». Le cookie est effacé, et sa
  copie refusée quand le pare-feu le signe sur `sessionGeneration`.
- Un consentement retiré laissait ses codes utilisables, une actualisation en cours gardait ses jetons, et les jetons
  échangés par un autre client, ou ceux où le compte est celui qui agit, restaient actifs.
- Un jeton échangé d'un autre est révoqué avec lui, et aucun n'est donné pour un jeton révoqué entre-temps.
- Un lien de connexion envoyé à l'ancienne adresse ne connecte plus après un changement d'adresse.
- Les courriels ne saluent par le nom qu'à l'adresse vérifiée du compte : une inscription pouvait envoyer un texte choisi
  par son auteur, lien compris, à l'adresse de n'importe qui.
- L'adresse actuelle est avertie dès qu'un changement d'adresse est demandé, et de nouveau une fois fait.
- Une réinitialisation du mot de passe révoque aussi les jetons liés à aucune session.

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.
- Un nouveau mot de passe, changé, réinitialisé ou retiré, abandonne le changement d'adresse en attente et met fin à son
  lien. Quelqu'un qui avait inscrit l'adresse d'une autre personne, ou volé le mot de passe, pouvait garder ce lien, le
  suivre après que la personne avait réinitialisé le mot de passe, et reprendre le compte.
- Une réinitialisation du mot de passe qui prouve l'adresse pour la première fois retire les autres moyens de connexion
  que quelqu'un d'autre avait pu ajouter avant : sa clé d'accès ouvrait encore le compte, et la personne ne pouvait pas
  la retirer.
- Une identité fédérée n'est liée que par la réponse du départ que la personne a confirmé, reconnue à son `state` : quand
  elle avait laissé une liaison en plan chez le fournisseur, une page d'un autre site pouvait, dix minutes durant, la
  renvoyer avec une identité à lui, qui était liée à son compte et pouvait ensuite s'y connecter (audit P-2).
- Les clés privées de signature de la base de données sont toujours chiffrées, comme les secrets TOTP : le module `oidc`
  refuse de démarrer sans `secrets.kms_key`, et une clé en clair ne signe rien, puisque quiconque pourrait écrire sa
  ligne la choisirait. Voir [la mise à niveau](doc/fr/installation.md#mise-à-niveau-depuis-08).
- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.8.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.4, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.
- Les pages dessinent avec les nouveaux `Button` et `Alert` de `phil/ux-kit-bundle` : un bouton destructeur ou un
  refus prend `danger`, un bouton d'envoi `primary` ; les refus et les avis, rendus avec la page, n'ont pas de rôle
  live.

### Corrigé

- Les codes, les jetons, les sessions et les blocages durent le temps prévu autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.8.0-alpha - 2026-12-18

### Ajouté

- `password.strength_meter`, éteinte par défaut : les formulaires qui choisissent un mot de passe — inscription,
  réinitialisation, page du compte — placent le champ dans la recette `password-strength` du Symfony UX Toolkit, dont
  la jauge quitte le rouge à `password.min_score` et dont les libellés sont traduits (`password.strength.0` à
  `password.strength.4`). C'est une indication, jamais un barrage : la recette n'a pas de `minScore`, et le serveur
  reste juge. L'application installe d'abord la recette.
- L'octroi d'échange de jetons (RFC 8693), éteint par défaut (`oidc.token_exchange`) : un client confidentiel échange
  un jeton d'accès qu'il détient — émis pour lui, ou pour une de ses ressources — contre un autre, pour la ressource
  qu'il nomme parmi les siennes (`resource`, ou `audience`), avec les portées du jeton ou moins, jamais
  `offline_access`. Le nouveau jeton ne vit pas plus longtemps que celui échangé, dans sa famille et sa session, si
  bien que ce qui met fin à l'un met fin à l'autre. Un jeton d'acteur, le jeton d'accès de la personne qui agit, la
  nomme dans `act`, vérifié comme une délégation. La découverte annonce l'octroi une fois allumé.
- La revendication `act` aussi dans la réponse de userinfo et dans le jeton de déconnexion d'une session où la personne
  a agi pour un autre compte ; ce jeton de déconnexion nomme le compte représenté dans `sub`, comme les jetons.
  `claims_supported` annonce `act` dès que l'application branche un service `Delegations`.
- `passkey/_invitation.html.twig`, une invitation à se connecter avec une clé d'accès, la même pour tous, montrée sur
  les pages du mot de passe oublié et du lien de connexion avec le module `passkeys`, et offerte au formulaire de
  connexion de l'application.
- `phil:identity-provider:seal-totp-secrets`, avec le module `totp` : chiffre sous `secrets.kms_key` les secrets TOTP
  qu'une version antérieure gardait en clair. À lancer une fois après la mise à jour.

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain. Les
  valeurs qu'un modèle ou un réglage refuse lèvent `Phil\Ddd\Exception\InvalidValue` au lieu du
  `Domain\Exception\InvalidValue` du bundle, retiré sans alias : une application qui l'attrape change son `use`, et il
  n'implémente plus `IdentityProviderException`. `VerificationFailed` et `AuthorizationError` implémentent
  `Phil\Ddd\Exception\DomainError` : une application les attrape avec les autres erreurs du domaine d'un seul `catch` ;
  `MalformedInput`, des octets qu'un lecteur n'a pas pu lire, n'est pas une erreur du domaine et reste tel quel.
- Quand une personne agit pour un autre compte, le code n'est émis qu'une fois que ce compte a consenti lui-même au
  client, comme la personne qui agit l'a fait sur la page de consentement ; sinon l'autorisation répond
  `consent_required`. Un client de première partie ne demande ni l'un ni l'autre.
- `LogoutNotifier::sessionEnded()` prend un quatrième argument, `$acting`, le compte dont parlaient les jetons de chaque
  client et ses acteurs ; `SendLogoutToken` porte `$actors`, et `LogoutTokens::issue()` les prend.
- `Tokens::bearer()` rend la revendication `act` du jeton en quatrième élément.
- `GrantRepository::forget()` retire aussi les codes et les jetons qui nomment le compte parmi leurs acteurs.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- `SecretCipher` gagne `isEncrypted()`, et `SecondFactorRepository` gagne `totpAccountIds()`. La propriété de
  `TotpCredential` est `$ciphertext`, lue par `ciphertext()` au lieu de `storedSecret()`, et `sealAgain()` la remplace ;
  la colonne reste `secret`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Les secrets TOTP sont toujours chiffrés : le module `totp` refuse de démarrer sans `secrets.kms_key`, et
  `secrets.allow_plaintext_secrets` ne couvre plus que les clés privées de signature. Un secret gardé en clair par une
  version antérieure n'ouvre aucun code, puisque quiconque pourrait écrire la ligne choisirait les codes :
  `phil:identity-provider:seal-totp-secrets` les chiffre. Doctrine Doctor ne signale plus `TotpCredential::$secret`.
- Une inscription par le formulaire cherche l'adresse, hache le mot de passe, écrit le nouveau compte et envoie son
  lien une fois la réponse partie (`Accounts::registerAfterResponse()`) : une adresse connue et une neuve répondent dans
  le même temps, sans que l'écriture de plus d'un nouveau compte les distingue. L'adresse, le mot de passe et le nom
  sont encore vérifiés avant la réponse.
- La demande d'un lien de connexion cherche l'adresse, signe le lien, l'envoie et le journalise une fois la réponse
  partie, comme une réinitialisation.
- Un compte désactivé est refusé comme un mauvais mot de passe, par toute méthode : `DisabledAccountException` porte le
  message `Invalid credentials.`, et une connexion par mot de passe vérifie d'abord l'empreinte gardée, si bien que ni
  le temps ni le message ne disent que l'adresse a un compte. La clé `account.disabled` n'est plus montrée, et le refus
  ne compte pas pour le verrou.
- L'effacement d'un compte supprime les codes et les jetons émis pendant qu'il agissait pour un autre compte, qui le
  nomment.
- Refuse `symfony/mailer` et `symfony/mime` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution
  quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ;
  `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et
  `CVE-2026-149608`.
- Exige `phil/passwords` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

### Corrigé

- `passkey/_sign_in.html.twig` avec `{conditional: false}` éteint la médiation conditionnelle : le filtre `default`
  lisait `false` comme vide et la gardait allumée.
- `tests/Conformance/compose.yaml` prend `var/conformance` à la racine du dépôt comme défaut de
  `PHIL_CONFORMANCE_WORK`, comme `run.sh`, si bien que `docker compose` fonctionne sans le script.

## 0.7.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.3, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-bundle`,
  `symfony/security-core` et `symfony/security-http` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-bundle` `CVE-2026-149632` (élevé), `CVE-2026-149612` et
  `CVE-2026-149650` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ;
  `symfony/security-http` `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.7.0-alpha - 2026-12-15

### Sécurité

- Un lien de réinitialisation est aussi signé sur l'adresse à laquelle il a été envoyé, et `Accounts::resetPassword()`
  vérifie cette adresse sous le verrou de la ligne du compte : un lien encore en circulation à une ancienne adresse ne
  pose plus de mot de passe une fois le changement d'adresse confirmé (audit P-1). Les liens de réinitialisation envoyés
  avant la mise à jour cessent de fonctionner ; la personne en redemande un.
- Une identité fédérée n'est liée à un compte connecté que si le compte l'a demandé : le formulaire de
  `/account/identities` envoie à `phil_identity_provider_external_link` (`POST /account/identities/link/{provider}`),
  après une preuve récente (`PHIL_STEP_UP`) et avec son jeton CSRF, ce qui garde l'intention dans la session dix minutes
  (`LinkIntents`) ; le retour la prend une fois, pour ce compte et ce fournisseur. Une session seule qui atteignait le
  retour ajoutait une façon de se connecter au compte. `ExternalIdentities::resolve()` prend `$linkAsked` et refuse
  avec `external.link_unconfirmed` sinon ; `ExternalAuthenticator` et `ExternalController` prennent `LinkIntents`
  (audit P-2).
- La page de confirmation d'un lien de connexion porte un jeton CSRF de la session, `phil_identity_provider_login_link`,
  que `LoginLinkIntentListener` vérifie avant que l'authentificateur `login_link` consomme le lien : un autre site ne
  peut plus envoyer un lien de son propre compte depuis le navigateur d'un visiteur et le connecter à ce compte. Un
  `_token` parmi les paramètres du lien est écarté (audit P-24).
- Le point de jetons vérifie l'expiration, l'adresse de redirection et le vérificateur PKCE d'un code avant de le marquer
  utilisé : qui détient un code intercepté sans son vérificateur ne le dépense pas et ne révoque pas, en le rejouant,
  les jetons qu'il a donnés (audit P-100).
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.

### Modifié

- `tests/Conformance/run.sh` joue la suite de conformité de l'OpenID Foundation en `release-v5.3.5` par défaut. Les
  plans Basic OP, Config OP et RP-Initiated Logout OP passent comme avant, avec les trois mêmes avertissements
  expliqués ; `doc/openid-conformance.md` nomme les écarts que les plans laissent de côté.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.6.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Une réponse de clé d'accès est lue et vérifiée par `phil/webauthn`, la vérification que ce bundle partage maintenant
  avec `phil/webauthn-step-up` : des données client dont le `crossOrigin` est autre chose que `false` comptent comme un
  cadre d'une autre origine, là où seul `true` comptait, et des données d'authentificateur de plus de 4096 octets sont
  refusées avant d'être lues.
- Se déconnecter ferme la ligne de la session, comme le dit `sessions.md` : `SessionListener::onLogout()` passait après
  le `SessionLogoutListener` de Symfony, qui avait déjà vidé la session PHP où se trouve l'identifiant de la ligne, si
  bien que la session restait ouverte dans la liste des appareils et sessions jusqu'à son délai d'inactivité ou son âge
  maximal. Il écoute maintenant à la priorité 8.
- L'inscription et le mot de passe oublié répondent dans le même temps à une adresse connue et à une adresse inconnue :
  les courriels du bundle sont rendus et envoyés au `kernel.terminate`, une fois la réponse partie, par
  `AfterResponseAccountMailer`, qui décore `AccountMailer` ; une réinitialisation est alors cherchée, signée et envoyée,
  et les événements `identity.account.registered` et `identity.account.registration_for_known_email` sont alors
  enregistrés, avec ce qu'une application envoie à partir d'eux. `TerminateAfterResponse` exécute le travail gardé au
  `kernel.terminate`, au `console.terminate` et à la remise à zéro des services, dans la langue de la requête, dans le
  même processus — rien n'attend dans une file — ; une erreur d'un transport est levée une fois les autres messages
  partis.
- Un compte verrouillé fait vérifier son empreinte gardée, la réponse jetée, avant que son mot de passe soit refusé, et
  le refus est celui d'un mauvais mot de passe : une `LockedAccountException`, une `BadCredentialsException` dont la clé
  de message est `Invalid credentials.`, qui ne compte pas vers le verrou. Les clés de traduction `account.locked` et
  `error.account.locked` sont retirées.

### Ajouté

- La revendication `act` (RFC 8693, section 4.1) : un compte peut agir pour un autre quand l'application donne au
  nouveau port `Application\Contract\Delegations` un alias vers un service, comme celui de `phil/delegated-accounts`. Le
  code porte alors sur le compte représenté, et son jeton d'accès, son jeton d'identité et l'introspection nomment les
  acteurs dans `act`, imbriqués, chacun par son `sub` pour le client. La chaîne est vérifiée quand le code est émis
  (`access_denied`), échangé et actualisé (`invalid_grant`, une actualisation révoquant sa famille), lu par
  l'introspection (`active: false`) et par userinfo (`invalid_token`) : un acteur désactivé ou supprimé, un compte nommé
  deux fois, une délégation que l'application ne permet plus, ou plus d'acteurs que `oidc.actor_chain_limit` (1 par
  défaut, 5 au plus), et elle est refusée. `AuthorizationCode::actors()`, `IssuedToken::actors()`,
  `Application\Oidc\Actors`, `ProviderSettings::$actorChainLimit`, et les derniers arguments facultatifs `delegations`
  d'`Authorization` et de `Tokens`. `identity.oidc.tokens_issued` enregistre l'acteur le plus proche dans `actor`. Voir
  [Mise à niveau depuis 0.5](doc/fr/installation.md#mise-à-niveau-depuis-05).
- `Application\Contract\AfterResponse`, et les arguments facultatifs `afterResponse` d'`Accounts` et d'`AccountLinks`.
- La page d'activité récente, `/account/activity` (route `phil_identity_provider_activity`) : les connexions et
  tentatives échouées, les appareils et méthodes, et les changements sensibles du compte sur les `activity.days`
  derniers jours, au plus `activity.limit`, le plus récent d'abord, chacun avec son groupe, sa date et l'appareil de sa
  session, liée depuis la page du compte, derrière une preuve récente (`step_up.attribute`). Elle lit ce que le paquet
  écrit déjà dans `phil/audit-bundle`, par `AuditBundleActivityLog`, ou un `Application\Contract\ActivityLog` de
  l'application nommé dans `activity.log` ; le module `activity` n'est actif que s'il y a un journal à lire.
  `RecentActivity`, `ActivityEntry` (avec `session()` et `device()`), `ActivityKind` et
  `IdentityEventType::activityKind()`, qui dit où va chaque événement.
- `identity.session.opened` enregistre le nom grossier de l'appareil de la session (`device`, comme « Firefox on
  Linux »), pour que la page d'activité récente le nomme encore une fois la session fermée.
- `Infrastructure\Audit\JsonPayloadReader`, le `PayloadReader` sur lequel `AuditBundleActivityLog` se rabat quand
  l'application n'en donne pas : une charge écrite en objet JSON d'au plus 4096 octets, lue comme ses champs
  scalaires, ses valeurs imbriquées laissées de côté.
- Avec phil/rate-limit-bundle, `Infrastructure\Abuse\AbuseReports` signale à son canal d'abus commun une connexion
  ratée à un compte connu, un compte verrouillé, un jeton de rafraîchissement réutilisé, une connexion refusée par
  `login_throttling` et une inscription refusée par ses limites, sans le compte ; le canal nomme le client par son
  réseau anonymisé. `AccountController` le prend en dernier argument.

### Modifié

- `Domain\WebAuthn\RelyingParty` vérifie les deux cérémonies avec `Phil\Webauthn\Verifier`, et `verifyAssertion()`
  rend une `Phil\Webauthn\VerifiedAssertion`. `Application\Passkeys::signIn()` rend le compte et cette assertion, au
  lieu de dire si l'utilisateur a été vérifié.
- Une connexion par une clé d'accès synchronisée entre appareils inscrit la preuve RFC 8176 `swk` au lieu de `hwk`, la
  règle que suit `phil/webauthn-step-up` : les deux comptent parmi les preuves fortes, et l'`amr` d'un jeton
  d'identité dit laquelle c'était. Un client ou une application qui exige `hwk` dans l'`amr` pour reconnaître une clé
  d'accès doit accepter `swk` aussi, sinon les clés synchronisées par une plateforme (trousseau iCloud, gestionnaire de
  mots de passe de Google) ne passent plus.
- Le bundle exige `phil/webauthn`.
- Exige `phil/passwords` 0.4.0-alpha, publiée en même temps que cette version, dont le dictionnaire des mots de passe
  courants est la liste mesurée de SecLists ; les versions antérieures ne sont plus acceptées.
- Le signalement au canal commun d'abus demande `phil/rate-limit-bundle` 0.3, la première version qui a
  `AbuseReporter`.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

### Retiré

- `Domain\WebAuthn\Cbor`, `AuthenticatorData`, `ClientData`, `CoseKey`, `PublicKey` et `VerifiedAssertion`, désormais
  ceux de `phil/webauthn`, et `Domain\Encoding\Der::rsaPublicKey()` et `p256PublicKey()`. Les cibles de fuzzing
  `cbor`, `authenticator-data` et `client-data` sont passées à `phil/webauthn`.

## 0.5.0-alpha - 2026-12-08

Un changement d'adresse attend son lien, et les données d'un compte passent à phil/privacy-bundle. Voir [Mise à niveau
depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).

### Ajouté

- Un test de chaque dépôt relit un jeton de lien à America/Toronto à l'instant où il a été gardé (audit T1, corrigé
  par les colonnes `datetime_utc_immutable`) ; les tests des liens partent leur horloge factice de l'heure du système en
  UTC.
- `AccountErasure` remet et efface ce que le bundle garde d'un compte. `export()` remet le compte, ses adresses,
  sessions, clés d'accès, seconds facteurs, identités liées, consentements et jetons actifs, jamais un secret ;
  `erase()` ferme les sessions par la déconnexion en canal arrière, révoque les familles des autres jetons, supprime les
  codes, jetons, consentements, clés d'accès, seconds facteurs, identités liées, adresses, liens gardés et sessions,
  puis efface le compte par `Account::erase()` : fermé, son adresse remplacée par `<identifier>@erased.invalid`, son
  nom, son mot de passe, son téléphone, ses rôles et son adresse en attente retirés, sa ligne et son identifiant gardés.
  Il journalise `identity.account.erased` une fois et termine, relancé, un effacement interrompu.
- Avec `phil/privacy-bundle` installé (suggéré, requis en développement), `IdentityPrivacy` lui remet cet export et cet
  effacement comme module `identity_provider`, la personne concernée étant l'identifiant du compte ; son rapport dit
  `pseudonymised` pour `phil_identity_account` et `deleted` pour les autres tables des magasins allumés.
- `AccountSessionRepository::forAccount()` et `forget()`, `GrantRepository::forget()`, `Account::isErased()` et
  `Account::ERASED_DOMAIN`.

### Modifié

- Un changement de l'adresse de connexion attend que le lien envoyé à la nouvelle adresse soit suivi.
  `Accounts::changeEmail()` garde la nouvelle adresse dans `Account::pendingEmail()`, une nouvelle colonne nullable
  `pending_email`, journalise `identity.account.email_change_requested` et dit si un changement attend ; demander
  l'adresse actuelle l'abandonne. La page du compte envoie le lien de la nouvelle route `/confirm-email`
  (`AccountLinks::sendEmailChange()`, `SignedLinks::CHANGE`, signé sur l'adresse et sur celle qui attend) et montre
  l'adresse qui attend ; le suivre et confirmer lance `Accounts::confirmEmailChange()`, qui fait le changement sous un
  verrou de la ligne du compte, vérifiée, journalise `identity.account.email_changed`, et refuse avec `409` une adresse
  qu'un autre compte a prise entre-temps. L'ancienne adresse reçoit alors un avis (`AccountLinks::sendEmailChanged()`),
  et la page envoie la nouvelle adresse au fournisseur de clés d'accès quand le compte qui y est connecté est celui qui
  a changé. D'ici là, le compte se connecte et reçoit ses liens de réinitialisation à l'ancienne adresse, et c'est
  celle-là qu'on envoie au fournisseur de clés d'accès.
- `AccountMailer` gagne `sendEmailChange()` et `sendEmailChanged()`, avec les gabarits `email/confirm_email` et
  `email/email_changed` ; une implémentation à soi les ajoute.
- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.
- `PasswordCheckSemaphore` prend ses places par un sémaphore de `symfony/semaphore`, qui rejoint `require` : son
  `LockStore` tient chaque place comme un verrou de la `LockFactory` donnée, à partir d'une place de départ tirée au
  hasard, au lieu de la ronde sur les verrous que le bundle codait lui-même. Le constructeur, la configuration, l'attente
  et le refus avec `password.busy` ne changent pas. Les verrous sont renommés `phil_identity_provider.password_check_0`
  et suivants, au lieu de `phil_identity_provider.password_check.0` : tant que deux versions du bundle tournent côte à
  côte sur un serveur pendant un déploiement, chacune plafonne ses propres processus.
- `RelyingParty::verifyRegistration()` sans moment vérifie les certificats d'une attestation à l'heure de
  `Clock::get()` de Symfony, et non plus à celle du système : un test qui fige l'horloge la fige aussi.
- Les clés Ed25519 signent avec l'`alg` `Ed25519` de la RFC 9864, et non plus `EdDSA`, qu'elle déprécie : l'en-tête
  des jetons, le jeu de clés et le document de découverte disent `Ed25519` ; les octets de la signature ne changent pas.
  `SigningAlgorithm::EdDSA` est renommé `SigningAlgorithm::Ed25519`, enregistré comme `Ed25519`. `EdDSA` est encore lu,
  comme `Ed25519` : dans `oidc.algorithm`, dans l'`alg` de la clé d'un client, et dans l'en-tête et la clé d'un jeton à
  vérifier, pour que les jetons émis avant et les assertions de client signées ainsi se vérifient encore
  (`SigningAlgorithm::fromJose()`). Une clé de signature enregistrée est publiée avec l'`alg` de sa ligne. Voir [Mise à
  niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).
- `PrivateKey` construit ses clés par une instance de `JWKFactory`, et non plus par ses méthodes statiques, dépréciées
  dans `web-token/jwt-library` 4.3.0.
- Exige `phil/passwords` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- Requiert `web-token/jwt-library` 4.3.1 ou plus récente, qui corrige trois avis : ECDH-SS ne lit plus une clé privée
  RSA d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512, RSA-OAEP et RSA1_5 ne coûtent plus
  des secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités à nouveau pour chaque
  destinataire ; les versions antérieures, la 4.2 comprise, ne sont plus acceptées.
- La connexion par clé d'accès, que toute personne déconnectée peut poster, et son enregistrement lisent la réponse
  avec `RequestBody::read()` de phil/safe-http : un `Content-Length` qui déclare plus que `Passkeys::MAX_RESPONSE` est
  refusé avec `passkey.refused` avant qu'un octet soit lu, là où le corps était d'abord lu jusqu'à un octet au-delà de
  la limite ; une réponse sans longueur, ou plus longue que sa longueur ne le dit, est toujours lue jusqu'à un octet
  au-delà, pas plus loin. Requiert `phil/safe-http`.
- Le modèle de menaces nomme un nouveau risque ouvert : un jeton de rafraîchissement tourne avant l'émission des
  nouveaux jetons, si bien qu'une émission qui échoue entre les deux (une clé de signature hors d'atteinte, la base de
  données en panne) le dépense et déconnecte la personne, sans rien accorder. L'ordre est gardé exprès, et un test
  joue cet échec.
- Une connexion par mot de passe avec une adresse inconnue hache le mot de passe avec le hacheur d'`AccountUser` avant
  d'être refusée, de sorte qu'elle prend autant de temps qu'un mauvais mot de passe
  (`PasswordSignInListener::onUnknownAccount()`, à la priorité 258 de `CheckPassportEvent` ; l'écouteur prend la
  fabrique des hacheurs de mots de passe). L'écouteur de Symfony ne faisait rien pour le fournisseur du paquet : nommé
  par `id`, il laisse la classe d'utilisateur à `PasswordAuthenticatedUserInterface`, pour laquelle aucun hacheur n'est
  configuré. Une inscription avec une adresse connue hache aussi son mot de passe, et jette le hachage, comme celui
  d'un nouveau compte est haché.

## 0.4.4-alpha - 2026-12-02

### Ajouté

- Les clés d'accès dans le remplissage automatique du formulaire de connexion, par la médiation conditionnelle : à côté
  d'un champ d'identifiant dont l'`autocomplete` contient `webauthn`, comme `autocomplete="username webauthn"`, le
  contrôleur `passkey` de `passkey/_sign_in.html.twig` appelle `navigator.credentials.get()` avec
  `mediation: 'conditional'` quand `PublicKeyCredential.isConditionalMediationAvailable()` existe et dit oui. Le bouton
  abandonne la requête en attente et la relance quand sa propre cérémonie échoue ; `{conditional: false}` garde le
  bouton seul.
- L'API Signal de WebAuthn, par le nouveau contrôleur `passkey-signal` et `passkey/_signals.html.twig` :
  `/account/passkeys` envoie `PublicKeyCredential.signalAllAcceptedCredentials()` avec les clés d'accès qui restent et
  `signalCurrentUserDetails()` avec les noms du compte, et `/account` envoie `signalCurrentUserDetails()` après un
  changement du nom ou de l'adresse quand le compte a une clé d'accès. Chaque signal n'est envoyé que si le navigateur a
  sa méthode. `Passkeys::signals()` donne la partie de confiance, l'identifiant de l'utilisateur et les identifiants des
  clés en base64url, et les noms, comme un `PasskeySignals` ; `AccountController` prend `Passkeys` comme dernier
  argument.

## 0.4.3-alpha - 2026-12-01

### Sécurité

- Requiert `web-token/jwt-library` 4.2.6 ou plus récent, qui corrige les avis publiés le 2026-10-30 et le 2026-11-08 :
  la longueur d'une étiquette AES-GCM, les tailles de clé de `dir`, de l'encapsulation de clé AES et de RSA, le temps
  de RSA-OAEP et de RSA1_5, le coût d'un jeton forgé, et les clés de déchiffrement dans les traces de pile ; les
  versions antérieures ne sont plus acceptées.
- Requiert `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.4.2-alpha - 2026-11-29

Un lien de vérification épuisé alors que l'adresse ne pouvait être écrite fonctionne de nouveau.

### Sécurité

- `AccountLinks::consume()` prend le changement auquel mène le lien et le lance après que le jeton est épuisé, en un
  seul appel à `Application\Contract\Transactions::run()` : `/verify-email` épuise le jeton gardé et vérifie l'adresse
  ensemble, et une écriture ratée rend le lien au lieu de le laisser épuisé sur une adresse toujours non vérifiée.
  `AccountLinks` prend les transactions comme dernier argument ; sans elles, le travail s'exécute tel qu'il vient.
- `PasskeyAuthenticator`, auquel toute personne déconnectée peut poster, et `PasskeyController::register()` lisaient
  tout le corps avant que `Passkeys` borne la réponse à `Passkeys::MAX_RESPONSE`. Les deux lisent le flux jusqu'à un
  octet au-delà de cette limite, pas plus loin, pour qu'une réponse plus longue soit refusée avec `passkey.refused`
  sans être gardée.

### Corrigé

- `symfony/clock` est une dépendance : `PasswordCheckSemaphore` attend sur sa `MonotonicClock`, qu'une installation
  sans les dépendances de développement n'avait pas.

## 0.4.1-alpha - 2026-11-25

### Modifié

- Le premier paramètre de `Totp::__construct()` et de `Totp::fromBase32()` se nomme `$seed`, la graine des mots de
  passe à usage unique : un appel qui le nomme `secret:` le nomme `seed:`.

### Sécurité

- Requiert `twig/twig` 3.31.1 ou plus récent, qui corrige les avis de son bac à sable publiés le 2026-11-24.
- Un jeton de rafraîchissement lié à sa session applique `sessions.max_age` et `sessions.idle_timeout` : un
  rafraîchissement touche la session, la ferme au-delà de l'une ou l'autre borne — ses jetons révoqués, ses clients
  avisés, `identity.session.closed` écrit avec la raison — et est refusé avec `invalid_grant`, pour qu'une session
  jamais plus touchée ne puisse continuer d'émettre des jetons par le rafraîchissement. Dans les bornes, un
  rafraîchissement compte comme l'activité de la session ; aucun jeton de rafraîchissement d'une session n'expire après
  `sessions.max_age`. `Tokens` prend `Sessions`, en dernier et facultatif, et `Sessions::endsAt()` donne la fin d'une
  session à son âge maximal.

## 0.4.0-alpha - 2026-11-24

Les comptes prennent des identifiants de 36 caractères au plus, une adresse canonique, un état à la place de
`disabled_at` et une table d'adresses, à migrer en deux mises à jour ; une table de familles révoquées à migrer ; les
instants sont écrits en UTC, une base écrite dans un autre fuseau horaire à convertir une fois ; une assertion de
client nomme l'émetteur seul dans son `aud`, et un client sans PKCE envoie un `nonce` ; les sessions se ferment après
deux heures sans requête et douze heures après leur ouverture, à moins que `sessions.idle_timeout` et
`sessions.max_age` ne disent autre chose ; un lien de connexion est consommé par le bouton de la page qu'il ouvre.
Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `accounts.id_generator` et le port `Application\Contract\AccountIdGenerator`, qui donne à un nouveau compte son
  identifiant : `ulid`, par défaut (`Application\Identifier\UlidAccountIdGenerator`), `uuid_v7`
  (`UuidV7AccountIdGenerator`, par le composant Uid), ou un service de l'application. `Account::ID_PATTERN` et
  `ID_MAX_LENGTH` : de 1 à 36 lettres, chiffres et traits d'union. `Accounts` prend le générateur, en dernier et
  facultatif.
- La forme canonique de l'adresse de connexion, `Account::emailCanonical()`, colonne `email_canonical`, unique : une
  inscription avec une autre graphie d'une boîte connue répond comme pour l'adresse connue, et un changement vers elle
  est refusé avec `email.taken`. Le port `Application\Contract\AddressCanonicalizer`, `Application\EmailCanonicalizer`,
  `accounts.strip_subaddress` et `accounts.canonicalizer` ; `AccountRepository::findByCanonicalEmail()`. `Accounts`
  prend le canonicaliseur, en dernier et facultatif.
- Les adresses par usage : `Domain\Account\AddressPurpose` (`sign_in`, `recovery`, `notices`),
  `Domain\Model\Account\AccountAddress` dans la table `phil_identity_address`, avec une forme canonique unique pour
  chaque usage, `Domain\Contract\AccountAddressRepository` avec ses magasins Doctrine et en mémoire, et
  `Application\AccountAddresses` (`set()`, `verify()`, `addressFor()`, `of()`, `get()`, `remove()`) ; les événements
  `identity.address.set`, `identity.address.verified` et `identity.address.removed`, et la clé
  `error.address.sign_in`, en anglais et en français.
- Les états génériques d'un compte : `Domain\Account\AccountState` (`active`, `pending`, `suspended`, `closed`),
  `Account::state()`, `stateChangedAt()` et `changeState()`, et `Accounts::changeState()`, qui journalise
  `identity.account.state_changed` et ferme les sessions d'un compte qui quitte `active`.
- `links.mode: stored` : les liens qui vérifient une adresse et réinitialisent un mot de passe portent un jeton
  aléatoire dont `phil_identity_link_token` garde le condensé à clé (`Domain\Model\Link\LinkToken`,
  `Domain\Contract\LinkTokenRepository` avec ses magasins Doctrine et en mémoire), consommé une fois et révocable.
  `SignedLinks` prend le magasin, en dernier et facultatif, et gagne `isStored()`, `consume()` et `revoke()` ;
  `AccountLinks::consume()` et `revoke()`, qui journalise `identity.links.revoked`. `phil:identity-provider:purge`
  retire les jetons expirés.
- `lockout.enabled` — `lockout: false` — et `LockoutPolicy::$enabled` : les connexions ratées sont comptées et ne
  verrouillent rien, la devinette étant laissée à `login_limiter`.
- L'attestation des clés d'accès : `passkeys.attestation` (`conveyance`, `trusted_roots`, `require_trusted`,
  `allowed_aaguids`, `denied_aaguids`, `backup`), `Domain\WebAuthn\AttestationPolicy`, `AttestationStatement`, qui
  lit les formats `none` et `packed` — attestation propre, et certificats chaînés aux racines de confiance —, et
  `AttestationType` (`none`, `self`, `unverified`, `trusted`). `Passkey::attestationFormat()` et `attestationType()`,
  colonnes `attestation_format` et `attestation_type` ; `RegisteredCredential` les porte. Une clé d'accès qui enfreint
  la politique est refusée avec `passkey.not_accepted`, en anglais et en français ; `identity.passkey.added` porte
  `aaguid`, `backup_eligible` et `attestation`. `RelyingParty` prend la politique, et `verifyRegistration()` le moment
  où les certificats sont vérifiés, tous deux en dernier et facultatifs.
- La source des clés de signature : `oidc.signing_keys` (`source`, `automatic_rotation`, `files`, `sealed`,
  `service`), les ports `Application\Contract\SigningKeySource` et `Application\Contract\Signer`, `SigningKeys` comme
  source `database`, `Application\Oidc\FileSigningKeys` pour des fichiers de clés, et
  `phil:identity-provider:seal-key`, qui scelle un fichier de clé sous `secrets.kms_key`.
  `phil:identity-provider:rotate-keys` gagne `--force`, et ne change rien sans lui quand `automatic_rotation` est faux.
- `PrivateKey::sign()` et `thumbprint()`, et `Application\Jose\LoadedKeys`, où `SigningKeys` garde la clé qu'il a
  déchiffrée et chargée. `Der::ecdsaSignature()` et `Der::certificate()`.
- La documentation des identifiants, des états, des adresses par usage, des liens gardés, de l'arrêt du verrouillage,
  de l'attestation et des sources des clés de signature.
- `password.semaphore` (`enabled`, `slots`, `wait`, `lock_factory`), allumé par défaut avec 4 places et une attente de
  3 secondes : `Infrastructure\Security\PasswordCheckSemaphore`, `SemaphorePasswordHasher` et
  `SemaphorePasswordHasherFactory`, un décorateur de `security.password_hasher_factory`, plafonnent les hachages et les
  vérifications de mots de passe des comptes calculés en même temps sur chaque serveur, par des verrous du composant
  Lock sur des fichiers flock par défaut ; passé l'attente, la connexion est refusée avec `password.busy`, qui ne compte
  jamais dans le verrouillage du compte.

### Modifié

- L'identifiant de compte de chaque table tient 36 caractères au plus au lieu de 26 fixes ; `Account::register()`
  accepte de 1 à 36 lettres, chiffres et traits d'union. `AccountUserProvider` distingue un identifiant d'une adresse
  par le `@` de l'adresse. Migration : lancez `bin/console doctrine:migrations:diff` et appliquez-la.
- `disabled_at` de `phil_identity_account` cède la place à `state` et `state_changed_at` : `Account::isDisabled()` est
  vrai dans tout état sauf `active`, `disabledAt()` lit quand le compte a cessé de se connecter, et `enable()` prend le
  moment du changement. Migration :
  `UPDATE phil_identity_account SET state = 'suspended', state_changed_at = disabled_at WHERE
  disabled_at IS NOT NULL`, et `UPDATE phil_identity_account SET email_canonical = email`, avant que les colonnes
  deviennent obligatoires.
- `Account::register()` et `changeEmail()` prennent la forme canonique, en dernier et facultative ;
  `AccountRepository` gagne `findByCanonicalEmail()`.
- Avec une transmission autre que `none`, la déclaration d'attestation d'une nouvelle clé d'accès est lue : une
  déclaration `packed` dont la signature ne se vérifie pas refuse l'enregistrement.
- `Tokens`, `LogoutTokens` et `MetadataController` prennent une `SigningKeySource`, et `Jws::encode()` un `Signer` ;
  `SigningKeys` et `PrivateKey` en sont. `Jws::encode()` écrit le jeton lui-même et signe avec la clé que `PrivateKey`
  a chargée une fois — une clé OpenSSL pour RS256 et ES256, la clé secrète de libsodium pour EdDSA — au lieu de la
  reconstruire à chaque signature : une signature RS256 prend environ 2,2 ms au lieu de 3,6, ES256 environ 33 µs au
  lieu de 90.
- Une clé privée Ed25519 dont la moitié publique n'est pas celle de sa graine est refusée.
- Les tests de `phil:identity-provider:seal-key` lisent son message sans les sauts de ligne de la console, qui coupe
  ses blocs à 80 colonnes : un long chemin temporaire ne coupe plus `cannot be read` sur deux lignes.
- `MailerAccountMailer` prend les transports du composant Mailer (`Symfony\Component\Mailer\Transport\TransportInterface`)
  et un `Symfony\Component\Mime\BodyRendererInterface` à la place de `MailerInterface` ; chaque courriel de compte a
  une partie texte, `@PhilIdentityProvider/email/<message>.txt.twig`, qui écrit le lien en entier, et un
  `TrackingHeader` qui éteint le suivi des ouvertures et des clics du fournisseur. Le `SmsSender` par défaut est un
  `NotifierSmsSender` sur un texter des transports SMS, sans bus, à la place du service `texter`.
- `GrantRepository` gagne `revokeFamily()` et `isFamilyRevoked()` ; une implémentation à soi les ajoute. La nouvelle
  table `phil_identity_revoked_family` (`Domain\Model\Oidc\RevokedFamily`) garde les marques des familles révoquées,
  retirées par `phil:identity-provider:purge` une fois expirées. Migration : lancez
  `bin/console doctrine:migrations:diff` et appliquez-la.
- Chaque colonne d'instant des tables du bundle est mappée en `datetime_utc_immutable`, et chaque instant qu'une
  requête passe est typé ainsi : le type SQL est le même, et `doctrine:migrations:diff` n'écrit aucun changement.
- L'`aud` d'une assertion de client est l'émetteur seul, comme une chaîne (draft-ietf-oauth-rfc7523bis) :
  `ProviderSettings::assertionAudiences()` donne l'émetteur, et une assertion pour le point de terminaison des jetons
  ou avec ses audiences dans un tableau est `invalid_client`.
  `oidc.client_authentication.legacy_assertion_audiences`, éteint par défaut, et
  `ProviderSettings::$legacyAssertionAudiences`, en dernier et facultatif, acceptent de nouveau les deux.
- `AuthorizationRequestParser` refuse, avec `invalid_request` renvoyé au client, une requête qui ne porte ni défi PKCE
  ni `nonce` (RFC 9700, section 2.1.1) : un client enregistré avec `--pkce-optional` envoie un `nonce`.
  `oidc.require_nonce_without_pkce`, allumé par défaut, `ProviderSettings::$nonceWithoutPkce` et le deuxième argument
  d'`AuthorizationRequestParser`, tous deux facultatifs, lèvent la règle pour une suite de tests ; l'application de
  conformité le fait.
- Requiert la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig`
  3.31, `phil/passwords` 0.2, …), et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2, `symfony/http-client-contracts` 3.8, …). Le délai du
  verrouillage est calculé en entiers.

### Corrigé

- Les liens de vérification, de réinitialisation et de connexion passaient par `MailerInterface`, et les codes envoyés
  par texto par le texter `texter` : là où Messenger achemine `SendEmailMessage` et `SmsMessage` vers un transport
  asynchrone, comme le fait sa recette, le lien ou le code attendait dans la file, dans le transport des échecs et dans
  leurs sauvegardes, où le lire suffisait à prendre le compte. Ils sont remis aux transports dans la requête, et rien
  d'eux n'est mis en file.
- Quand deux requêtes présentaient un même code ou un même jeton de rafraîchissement, celle qui perdait pouvait
  révoquer la famille après que la gagnante avait employé l'autorisation et avant qu'elle enregistre ses nouveaux
  jetons, qui restaient alors valides. La famille est marquée révoquée avant ses jetons, et la gagnante lit la marque
  une fois ses jetons enregistrés : ils sont révoqués avec la famille et la gagnante est refusée.
- Les instants étaient écrits dans le fuseau horaire du processus et lus dans celui du lecteur : là où le serveur web
  et les workers ou la console tournaient dans des fuseaux différents, une expiration relue était décalée, et un jeton
  expiré pouvait être accepté. Ils sont écrits et lus en UTC quel que soit le fuseau horaire du processus.

### Sécurité

- Une session du fournisseur vivait aussi longtemps que PHP la gardait : un témoin de session volé restait bon. Une
  session se ferme après `sessions.idle_timeout` secondes sans requête, 7200 par défaut, et `sessions.max_age` secondes
  après son ouverture, 43200 par défaut ; `Sessions::touch()` et `Sessions::openFor()` la ferment comme depuis un autre
  appareil, ses jetons révoqués, et `identity.session.closed` porte la raison. `Sessions` prend les deux bornes, en
  dernier et facultatives ; 0 dans la configuration laisse une borne de côté.
- Un lien de connexion était consommé par le GET qui le suivait : un analyseur de courriel ou un aperçu de lien brûlait
  son usage unique et recevait la session. Le bundle met `check_post_only` sur l'authentificateur `login_link` de sa
  route de vérification (`LoginLinkPostOnlyPass`), et la route montre sur GET une page dont le bouton poste le lien,
  sans script, sans référent et hors des caches (`LoginLinkController::confirm()`, `login_link/confirm.html.twig`, les
  clés `login_link.confirm` et `action.sign_in_link`, en anglais et en français).
- Une rafale de connexions ratées répartie sur beaucoup de comptes et d'adresses passait sous les limiteurs et hachait
  chaque mot de passe en même temps, chaque hachage Argon2id prenant des dizaines de mébioctets, jusqu'à ce que le
  serveur manque de mémoire : les hachages attendent une place de `password.semaphore`.
- Les limiteurs des connexions et des inscriptions tiraient leurs comptes du HMAC de l'adresse et de l'identifiant sous
  `secret` lui-même, le même condensé que d'autres bundles gardaient pour la même adresse. `LoginRateLimiter` et
  `RegistrationRateLimiter` dérivent leurs clés par HKDF-SHA256 sous `phil_identity_provider.login_limiter` et
  `phil_identity_provider.registration_limiter` (`USAGE` de chacun). Les comptes repartent de zéro à la mise à jour.

## 0.3.0-alpha - 2026-11-20

Les liens des courriels pointent vers `public_origin`, et l'environnement `prod` refuse de démarrer sans lui ou sans
`framework.trusted_hosts` ; l'inscription est limitée par défaut ; les clés des tables prennent la collation binaire
sur MySQL et MariaDB, à migrer ; le fournisseur gagne les assertions de client, l'autorisation `client_credentials` et
les ressources, de nouvelles colonnes et une table à migrer, et des jetons de rafraîchissement liés à leur session par
défaut. Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `public_origin` : l'adresse canonique du site, comme `https://example.com`, vers laquelle pointent les liens envoyés
  par courriel. `Application\Contract\LinkOrigin`, le port qui met chaque lien sur elle, et
  `Infrastructure\Routing\RouterLinkOrigin`, qui génère le lien pendant que le contexte du routeur nomme cette origine
  et rend aussitôt le contexte de la requête ; l'origine et les liens sont lus par `phil/url`.
- `registration.rate_limit`, allumé par défaut : `per_ip` (`limit` 10, `interval` 1 heure), `per_address` (`limit` 5,
  `interval` 1 heure) et `resend_delay` (5 minutes), avec `Infrastructure\Security\RegistrationRateLimiter` et le
  service `phil_identity_provider.registration_limiter`. Une inscription refusée répond `429` avec le formulaire et
  `error.registration.too_many`, en anglais et en français.
- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  clés qui se comparent octet par octet sur MySQL et MariaDB.
- `OneTimeCodeAuthenticator::MAX_FAILURES` et `FAILURES` : les codes erronés d'affilée qu'une session peut poster.
- L'authentification des clients par `private_key_jwt` (RFC 7523) : un client confidentiel enregistre les clés
  publiques avec lesquelles il signe ses assertions — `Client::register()` et `ClientRegistry::register()` prennent
  `$jwks`, `--jwks` sur `phil:identity-provider:client:create` — et ne reçoit aucun secret.
  `Application\Oidc\ClientAssertions` vérifie la signature avec la clé que nomme le `kid`, `iss` et `sub`, `aud` —
  l'émetteur, ou le point de terminaison des jetons à l'origine de l'émetteur —, `exp`, `iat` et `nbf` dans
  `oidc.client_authentication.clock_skew`, une expiration au plus `oidc.client_authentication.assertion_max_lifetime`
  plus tard, et un `jti` employé une fois, consigné dans la nouvelle table `phil_identity_assertion`
  (`Domain\Model\Oidc\UsedAssertion`, `GrantRepository::useAssertion()`). `ClientRegistry::replaceJwks()`,
  `Client::replaceJwks()` et `phil:identity-provider:client:keys` remplacent les clés ; l'événement
  `identity.oidc.client_keys_replaced` (`IdentityEventType::ClientKeysReplaced`).
- `oidc.client_authentication.methods`, les méthodes que le fournisseur accepte — les quatre par défaut —, et
  `Domain\Oidc\ClientAuthMethod` ; `Client::accepts()` nomme la seule méthode de chaque client.
  `Tokens::authenticateClient()` prend la méthode et le chemin du point de terminaison des jetons, en dernier et
  facultatifs ; `ClientCredentials` lit `client_assertion_type` et `client_assertion`, et donne la méthode.
- L'autorisation `client_credentials` (`Tokens::clientCredentials()`) : un client confidentiel qui a enregistré des
  ressources demande un jeton d'accès pour lui-même, pour l'une de ses ressources, dont le `sub` est le client, sans
  jeton d'identité ni jeton de rafraîchissement ; userinfo le refuse. `oidc.extra_scopes` déclare les portées des
  ressources.
- Les ressources (RFC 8707) : `Client::resources()`, `allowsResource()`, `--resource` sur
  `phil:identity-provider:client:create` ; la `resource` d'une demande de jeton, comparée sous sa forme canonique, est
  l'`aud` du jeton d'accès et de l'introspection (`IssuedToken::audience()`, colonne `audience`). Les erreurs
  `invalid_target` et `unauthorized_client` (`OAuthError::invalidTarget()`, `unauthorizedClient()`).
- `oidc.refresh_token_bound_to_session`, allumé par défaut, et `oidc.session_max_age` : un jeton de rafraîchissement
  émis dans une session est refusé une fois la session fermée ou plus vieille que la borne, sa famille révoquée, et
  n'expire jamais au-delà de la borne. `Tokens` prend l'`AccountSessionRepository`, en dernier et facultatif.
- `oidc.id_token.acr`, `oidc.id_token.idp` et `oidc.id_token.session_start` : les claims facultatives `acr`, `idp` et
  `session_start` du jeton d'identité, listées par le document de découverte avec `acr_values_supported`.
- `Application\Contract\ClaimsProvider`, le port des claims qu'une application ajoute à userinfo, autoconfiguré avec
  l'étiquette `phil_identity_provider.claims_provider`, et `Application\Oidc\UserClaims`, qui les ajoute après les
  claims des portées et refuse un fournisseur qui répond une claim déjà posée. `Tokens::bearer()` donne le client du
  jeton comme troisième membre ; `UserinfoController` prend les `UserClaims`, en dernier et facultatifs.
- La déconnexion en canal arrière (OpenID Connect Back-Channel Logout 1.0), avec `oidc.backchannel_logout`
  (`enabled`, `bus`, `http_client`, `timeout`) : un client enregistre son adresse (`--backchannel-logout-uri`,
  `Client::backchannelLogoutUri()`, colonne `backchannel_logout_uri`) ; quand une session se ferme, `Sessions` avise les
  clients auxquels elle a émis des jetons par le port `Application\Contract\LogoutNotifier`, dont l'adaptateur
  `Infrastructure\Messenger\MessengerLogoutNotifier` distribue un `SendLogoutToken` d'identifiants par client ;
  `SendLogoutTokenHandler` poste le jeton de déconnexion que signe `Application\Oidc\LogoutTokens`, et lève
  `DeliveryFailed` sur une réponse en échec pour que Messenger réessaie. `Sessions` prend le `LogoutNotifier`, en
  dernier et facultatif ; le document de découverte annonce `backchannel_logout_supported` et
  `backchannel_logout_session_supported`. `symfony/messenger` et `symfony/http-client` sont suggérés.
- La stratégie du sujet, `oidc.subject` (`type`, `salt`) et `Domain\Oidc\SubjectType` : l'identifiant interne du
  compte (`account`, par défaut), un identifiant opaque le même pour chaque client (`public`), ou un identifiant par
  paire, par secteur (`pairwise`), dérivé par `Application\Oidc\Subjects` comme un HMAC-SHA256 sous le sel. Le secteur
  d'un client est l'hôte qu'il enregistre (`--sector-identifier`, `Client::sector()`, colonne `sector_identifier`) ou
  l'hôte que partagent ses adresses de redirection. Le jeton d'identité, le jeton d'accès, l'introspection, userinfo,
  le jeton de déconnexion et la vérification d'un `id_token_hint` l'emploient ; `Tokens::subject()` le donne, et le
  document de découverte nomme le type. `Claims::of()` et `UserClaims::of()` prennent le sujet, en dernier et
  facultatif.
- `Jws::unverifiedClaims()` : les claims d'un jeton lues sous les mêmes bornes, sa signature non vérifiée, pour
  apprendre le client que nomme une assertion de client.
- La documentation de l'authentification des clients, des familles de jetons, des jetons de rafraîchissement liés à
  la session, des ressources et de l'autorisation `client_credentials`, et les menaces des familles de jetons.
- La recette Flex dans `recipe/0.3` : la configuration de `recipe/0.1` avec `public_origin` lue de
  `APP_PUBLIC_ORIGIN`, nulle tant qu'elle n'est pas définie.

### Modifié

- Dans l'environnement `prod`, le bundle refuse de démarrer quand ni `public_origin` ni `framework.trusted_hosts`
  n'est défini. L'origine est lue au démarrage du noyau, dans chaque environnement : une origine avec un chemin, une
  requête, un fragment ou une adresse IP est refusée, et `localhost` n'est accepté qu'en mode débogage.
- `registration` est une section qui peut être éteinte : `registration: true` et `registration: false` gardent leur
  sens, et `registration: { rate_limit: false }` éteint les limites.
- `symfony/rate-limiter` rejoint `require`.
- `IssuedToken::accountId()` rend null pour un jeton de l'autorisation `client_credentials` ; la colonne `account_id`
  de `phil_identity_token` est nullable. `Client` gagne les colonnes nullables `jwks` et `resources` ;
  `Client::isPublic()` est faux pour un client avec des clés, et `Client::rotateSecret()` refuse un client sans secret.
  Migration : lancez `bin/console doctrine:migrations:diff` et appliquez-la.
- `TokenController::AUTH_METHODS` est retiré : le document de découverte liste les méthodes de
  `oidc.client_authentication.methods`, dont `private_key_jwt`, avec
  `token_endpoint_auth_signing_alg_values_supported`, et l'autorisation `client_credentials`. L'introspection répond
  `aud`.
- `phil:identity-provider:client:list` montre les clients avec des clés et leurs ressources.
- Un jeton de rafraîchissement d'une session terminée est refusé : mettez `oidc.refresh_token_bound_to_session: false`
  pour garder en vie les jetons de rafraîchissement d'une session fermée.
- `AccountLinks` et `LoginLinkController` prennent un `LinkOrigin`, en dernier et facultatif ; le lien de connexion
  est généré sans la requête. `AccountController` prend un `RegistrationRateLimiter`, en dernier et facultatif.
- Sur MySQL et MariaDB, les identifiants de chaque table, `email` de `phil_identity_account`, `client_id`,
  `account_id`, `session_id` et `family` là où ils sont, et `provider` et `subject` de `phil_identity_linked` prennent
  le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que génère l'ORM. Migration : lancez
  `bin/console doctrine:migrations:diff` et appliquez les `ALTER TABLE … MODIFY` qu'il écrit. PostgreSQL et SQLite
  gardent leur défaut, qui compare déjà les octets.
- Les tests génèrent à l'exécution les clés de P-256 avec une coordonnée courte : le dépôt ne garde aucune clé privée.

### Corrigé

- Un rafraîchissement qui restreint la portée garde `openid` : sa réponse porte toujours un jeton d'identité, et son
  jeton d'accès lit toujours userinfo.
- Le point de terminaison des jetons refuse avec `invalid_request` un paramètre facultatif — `code_verifier`,
  `scope` — de plus de 4096 octets, comme il le fait d'un paramètre obligatoire.

### Sécurité

- Les liens des courriels de réinitialisation, de vérification et de connexion étaient construits sur l'en-tête
  `Host` de la requête : une requête nommant un autre hôte envoyait à la personne un vrai lien signé vers cet hôte, et
  un clic livrait son jeton. Ils sont construits sur `public_origin`, ou sur un hôte que `framework.trusted_hosts` a
  accepté.
- L'inscription n'avait aucune limite : chaque requête coûtait un hachage de mot de passe, une ligne et un courriel.
- Le code de la deuxième étape pouvait être deviné sans limite dans une session : cinq codes erronés d'affilée
  déconnectent la session.
- Une session qui ne détient aucune preuve, comme une session rétablie par `remember_me`, répondait à `max_age` comme
  si sa personne venait de se connecter : elle se connecte de nouveau.
- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le client `App` était trouvé pour `app`, le
  sujet fédéré `AbC` pour `abc`, et une adresse avec un accent pour celle sans.

## 0.2.0-alpha - 2026-11-17

L'introspection, userinfo et le point de terminaison d'autorisation refusent ce qu'ils acceptaient, les modules qui
gardent des secrets demandent une clé ou une option explicite, l'adresse est vérifiée par un formulaire, et trois
contrats de dépôt gagnent une méthode.

### Ajouté

- `login_limiter` et le service `phil_identity_provider.login_limiter`, `Infrastructure\Security\LoginRateLimiter` :
  le limiteur que nomme le `login_throttling` du pare-feu par son option `limiter`. Il compte par adresse — un client
  IPv6 par son réseau /64 —, par identifiant et adresse, et par identifiant quelle que soit l'adresse, contre la
  devinette répartie sur beaucoup d'adresses ; ses clés sont des condensés à clé. Demande `symfony/rate-limiter`,
  suggéré. Son pool de cache est remis au `RateLimitGuard` de `phil/rate-limit`, qui rejoint `require` : dans
  l'environnement `prod`, un pool propre à chaque serveur fait échouer la construction du conteneur à moins que
  `login_limiter.single_server` soit vrai.
- `secrets.allow_plaintext_secrets`, faux par défaut : si les secrets TOTP et les clés privées de signature peuvent
  être gardés en clair quand `secrets.kms_key` est nul.
- `Application\Contract\Transactions`, avec `Infrastructure\Doctrine\DoctrineTransactions` et
  `Infrastructure\Memory\ImmediateTransactions` : un travail qui écrit dans plusieurs magasins à la fois.
- `Accounts::resetPassword()` : le mot de passe que demande un lien de réinitialisation, posé une fois.
- Le gabarit `account/verify` et les textes `title.verify` et `verify.confirm`, en anglais et en français.

### Modifié

- Avec le module `totp` ou `oidc`, un `secrets.kms_key` nul est refusé à moins que `secrets.allow_plaintext_secrets`
  soit vrai ; une clé sans `symfony/key-management` est refusée au lieu de se rabattre sur `PlainSecretCipher`. Poser
  une clé chiffre ce qui est écrit dès lors : le modèle de menaces dit comment remplacer ce qui a été écrit en clair
  auparavant.
- `GET /verify-email` montre une page qui demande de confirmer ; `POST /verify-email`, avec le lien et un jeton CSRF,
  vérifie l'adresse.
- `Accounts::changePassword()` prend `$keepSession` et ferme chaque autre session du compte ; `Accounts` prend
  `Sessions`, en dernier et facultatif.
- `AccountUser::isEqualTo()` compare le condensé du mot de passe : une session connectée avant que le mot de passe
  change ou soit retiré est déconnectée à sa prochaine requête.
- `AccountRepository::apply()` : un dépôt propre à l'application l'implémente, relisant la ligne et la tenant pendant
  que le changement s'applique. `Account::$createdAt` n'est plus une propriété en lecture seule, pour la même raison que
  celles de `TotpCredential`. Le schéma ne change pas.
- `Sessions` prend `Transactions`, en dernier et facultatif, et révoque les jetons d'une session avant de fermer la
  ligne.
- `SecondFactorListener::OPEN_ROUTES` : les routes ouvertes avant la deuxième étape, par leurs noms exacts.
- `AuthorizationRequestParser::PROMPTS` est public et ne contient plus `select_account` ; le document de découverte y
  lit `prompt_values_supported`.

- `GrantRepository::consumeCode()` et `GrantRepository::rotateToken()` : un dépôt propre à l'application les
  implémente, chacune par une écriture conditionnelle qui dit si cet appel a changé la ligne.
- `SecondFactorRepository::apply()` : un dépôt propre à l'application l'implémente, relisant la ligne et la tenant
  pendant que le changement s'applique.
- `TotpCredential::$secret` et `TotpCredential::$createdAt` ne sont plus des propriétés en lecture seule, pour que le
  magasin puisse relire la ligne par-dessus l'objet. Le schéma ne change pas.
- `doctrine/dbal` passe de `require-dev` à `require` : les magasins Doctrine nomment ses types et ses modes de verrou.
- `SigningKeys` prend une `LockFactory`, après l'horloge ; `symfony/lock` rejoint `require`, et `oidc.lock_factory`
  nomme le service, `lock.factory` par défaut.

### Sécurité

- `Tokens::introspect()` répond `active: false` pour les jetons d'un compte désactivé, comme `Tokens::bearer()` les
  refuse ; un jeton d'accès ou de rafraîchissement d'un compte désactivé était donné pour actif jusqu'à son expiration
  ou sa révocation.
- `Tokens::exchangeCode()` marque le code employé par `GrantRepository::consumeCode()` : deux requêtes présentant le
  même code en même temps pouvaient toutes deux recevoir des jetons ; la seconde est désormais refusée comme une
  réutilisation et révoque la famille.
- `Tokens::refresh()` fait tourner le jeton de rafraîchissement par `GrantRepository::rotateToken()` : deux requêtes
  présentant le même jeton de rafraîchissement en même temps pouvaient toutes deux le faire tourner ; la seconde est
  désormais refusée comme une réutilisation et révoque la famille.
- `SecondFactors` accepte un compteur TOTP et raye un code de récupération par `SecondFactorRepository::apply()`, sous
  `SELECT … FOR UPDATE` avec Doctrine : le même code présenté par deux requêtes en même temps pouvait être accepté deux
  fois ; il l'est désormais une fois.
- `SigningKeys` fait la première clé et chaque rotation sous le verrou `phil_identity_provider.signing_keys`, relisant
  les clés une fois le verrou tenu : des instances qui démarraient ou tournaient en même temps pouvaient laisser
  plusieurs clés actives ou en attente, les surnuméraires jamais retirées. Chaque lecture règle encore ce qu'un magasin
  de verrous non partagé ou des clés plus anciennes ont pu laisser : toutes sauf la dernière activée sont retirées, et
  toutes sauf la plus ancienne en attente supprimées, de la même façon sur chaque instance.
- Les modules `totp` et `oidc` ne gardent plus leurs secrets en clair sans qu'on le leur dise : une clé manquante, ou
  une clé sans le composant KeyManagement, gardait en clair dans la base les secrets TOTP et les clés privées de
  signature.
- `SecondFactorListener` n'ouvre que les routes qu'il nomme exactement et celles de `open_routes` : chaque route dont
  le nom commençait par `_`, `phil_identity_provider_challenge`, `phil_identity_provider_code` ou
  `phil_identity_provider_passkey_login` était accessible avant la deuxième étape d'une connexion.
- Un mot de passe nouveau ou réinitialisé ferme les autres sessions et les jetons qui y ont été émis, et
  `AccountUser::isEqualTo()` termine une session connectée avant le changement : une session volée avant le changement
  du mot de passe restait connectée.
- `Accounts::resetPassword()` pose le mot de passe par `AccountRepository::apply()`, seulement tant que le compte a
  encore le condensé et la date sur lesquels le lien a été signé : deux requêtes présentant le même lien de
  réinitialisation en même temps pouvaient toutes deux poser un mot de passe.
- `Accounts::recordFailedSignIn()` compte par `AccountRepository::apply()` : des connexions ratées en même temps
  pouvaient chacune écrire un compte périmé, retardant le verrouillage.
- `Sessions` révoque les jetons d'une session, puis la ferme, en une transaction : un échec entre les deux laissait la
  session fermée et certains de ses jetons actifs, sans moyen de terminer.
- Ouvrir le lien de `/verify-email` ne vérifie rien : les analyseurs des services de courriel qui ouvrent les liens
  vérifiaient l'adresse à la place de la personne.
- `Tokens::bearer()` refuse les jetons d'un client désactivé ou retiré : userinfo continuait de répondre à un client
  désactivé.
- `prompt=select_account` est refusé avec `invalid_request` et n'est plus offert par le document de découverte : le
  fournisseur ne montrait aucun choix de compte et émettait le code pour le compte connecté.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `PhilIdentityProviderBundle` et sa configuration `phil_identity_provider` : un module par méthode — `accounts`,
  `password`, `passkeys`, `totp`, `recovery_codes`, `login_link`, `sms`, `sessions`, `step_up`, `external`, `oidc` —,
  chacun avec ses routes, chargées par le chargeur de routes de type `phil_identity_provider`, ses tables, mappées pour
  Doctrine seulement quand il est allumé, et ses pages ; Argon2id ajouté en tête pour les mots de passe des comptes.
- Les comptes (`Accounts`, `Account`) : une inscription qui répond de même pour une adresse connue, des adresses
  vérifiées par des liens signés avec le `SignatureHasher` de Symfony Security (`SignedLinks`, `AccountLinks`), le nom,
  l'adresse et le mot de passe changés depuis la page du compte, les connexions ratées comptées vers un verrouillage
  progressif (`LockoutPolicy`).
- Les mots de passe vérifiés par `phil/passwords` (`PasswordRules`) : de 8 à 4096 caractères, un score minimal de
  l'estimateur de robustesse avec l'adresse et le nom du compte comme premières devinettes, et, quand c'est allumé,
  l'absence de Pwned Passwords par k-anonymat ; réinitialisés par un lien signé sur le condensé du mot de passe et la
  date de son dernier changement.
- Les clés d'accès (`Passkeys`, `RelyingParty`) : les cérémonies WebAuthn avec un lecteur CBOR borné (`Cbor`), les
  données de l'authentificateur, les clés COSE d'ES256, de RS256 et d'EdDSA, les données du client, le compteur qui
  doit avancer, une liste où renommer et retirer, le dernier moyen de connexion gardé ; l'authentificateur
  `PasskeyAuthenticator` et le contrôleur Stimulus `passkey`.
- L'application d'authentification (`SecondFactors`, `Totp`, RFC 6238) et les codes de récupération
  (`RecoveryCodes`), chaque code accepté une fois ; la deuxième étape d'une connexion (`SecondFactorListener`,
  `OneTimeCodeAuthenticator`).
- Les liens de connexion par l'authentificateur `login_link` de Symfony Security (`LoginLinkController`).
- La vérification d'un numéro de téléphone par un code envoyé par le port `SmsSender`, par le texter du composant
  Notifier par défaut (`PhoneVerification`, `NotifierSmsSender`).
- La réauthentification renforcée sur le mode sudo de Symfony Security 8.2 : `PHIL_STEP_UP` (`StepUpVoter`), qui
  demande une réauthentification par `requestReAuthentication()`, les preuves de chaque méthode déclarées par
  `AuthenticationMethodBadge` (RFC 8176), le point d'entrée et la page de réauthentification.
- Les appareils et les sessions (`Sessions`, `AccountSession`, `SessionListener`) : une ligne par session connectée,
  fermée une à une ou toutes à la fois depuis un autre appareil, fermée avec les jetons du fournisseur qui y ont été
  émis ; une connexion depuis un nouvel appareil marquée risquée et signalée par courriel.
- Les identités fédérées par le port `ExternalProvider` (`ExternalIdentities`, `ExternalAuthenticator`) : une identité
  liée à un compte, jamais fusionnée sur une adresse que son fournisseur n'a pas vérifiée.
- Le fournisseur OpenID Connect (`Authorization`, `Tokens`, `SigningKeys`, `ClientRegistry`) : la découverte, un jeu
  de clés dont les clés sont publiées avant de signer et gardées après leur retrait, le flux par code d'autorisation
  avec PKCE S256 (`AuthorizationRequestParser`) — exigé de chaque client à moins qu'un client confidentiel soit
  enregistré sans, et un vérificateur refusé pour un code émis sans défi —, la demande d'autorisation gardée comme
  chemin cible du pare-feu à travers toute connexion, les jetons d'identité et d'accès (RFC 9068), les jetons de
  rafraîchissement tournés avec détection de réutilisation, userinfo avec le jeton d'accès dans l'en-tête ou un corps
  de formulaire (RFC 6750), la révocation (RFC 7009), l'introspection (RFC 7662), la déconnexion initiée par la partie
  de confiance, le consentement par client, l'émetteur dans la réponse d'autorisation (RFC 9207).
- Les signatures JSON Web par `web-token/jwt-library` (`Jws`, `PrivateKey`) : des clés RS256, ES256 et EdDSA comme
  JSON Web Keys, des jetons bornés avant que la bibliothèque les lise, vérifiés avec le seul algorithme de la clé que
  nomme leur `kid` ; le banc d'essai `JwsBench`.
- Les commandes `phil:identity-provider:client:create` (avec `--pkce-optional`), `client:list`, `client:disable`,
  `rotate-keys` et `purge`.
- Les magasins Doctrine et en mémoire de chaque module, testés sur SQLite, MySQL 8.4 et PostgreSQL 17.
- La piste d'audit par `phil/audit-bundle` quand il est installé (`AuditBundleRecorder`), les événements
  `IdentityEvent` avec des identifiants seulement, les secrets scellés par le composant KeyManagement quand une clé est
  configurée (`KeyManagementSecretCipher`), les courriels par le composant Mailer (`MailerAccountMailer`).
- Des gabarits dessinés avec les recettes du kit, en anglais et en français, et les cibles de fuzzing des lecteurs.
- La suite de conformité de l'OpenID Foundation dans Docker (`tests/Conformance`) : un fichier compose épinglé à une
  version de la suite, l'application contre laquelle elle joue, et `run.sh`, qui joue les plans Basic OP et Config OP.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec le modèle de menaces et le guide de
  l'évaluateur.
- La recette Flex sous `recipe/0.1` : le bundle enregistré, sa configuration avec les modules facultatifs éteints, ses
  routes.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
