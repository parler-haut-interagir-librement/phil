<!-- phil-dev source-sha256=af3e2b772d1e806819d6b5b8d89ffe2156006022c7bdfa6635590e559d3850bc -->
# Installation

```sh
composer require phil/identity-provider-bundle
```

La recette Flex du bundle l'enregistre, écrit `config/packages/phil_identity_provider.yaml` avec chaque module
facultatif désactivé, et `config/routes/phil_identity_provider.yaml` avec les routes des modules activés. La recette se
trouve dans le dépôt de recettes de PHIL, lu une fois que l'application déclare ce dépôt dans
`extra.symfony.endpoint` ; sans lui, enregistrez le bundle et écrivez la configuration à la main, comme ci-dessous. Le
pare-feu reste à écrire par l'application.

Le paquet exige PHP 8.5 ou une version plus récente avec les extensions `mbstring`, `openssl` et `sodium`, Symfony 8.2.2
ou une version plus récente, Doctrine ORM 3.7 ou une version plus récente et `web-token/jwt-library` 4.2 ou une version
plus récente ; le composant Rate Limiter compte les
inscriptions et, avec `login_limiter`, les connexions par identifiant. Le composant Mailer envoie ses courriels, le
composant Notifier ses messages texte, le composant KeyManagement chiffre ses secrets, StimulusBundle sert son
contrôleur de clés d'accès, et Symfony UX Twig Component avec les recettes du kit dessine ses pages : chacun est
facultatif. Les modules `totp` et `oidc` gardent des secrets, et
refusent de démarrer sans `secrets.kms_key` : ni les secrets TOTP ni les clés de signature de la base
de données ne sont jamais gardés en clair.

## Le bundle

```php
// config/bundles.php
Phil\IdentityProviderBundle\PhilIdentityProviderBundle::class => ['all' => true],
```

Le bundle associe à Doctrine les tables des modules activés et préconfigure le hacheur de mots de passe de ses
utilisateurs : Argon2id (`sodium`). Générez la migration des tables avec `bin/console doctrine:migrations:diff`.

## Mise à niveau depuis 0.9.1

- `nonce` de `phil_identity_code` et `audience` de `phil_identity_token` passent de 255 à 2048 caractères : exécutez
  `bin/console doctrine:migrations:diff`, puis migrez. Aucune ligne ne change.
- Avec le module `recovery_codes`, sauf si `secret` est écrit en clair dans la configuration, les codes de récupération
  faits avant cette version ne marchent plus : leur clé était connue. Demandez à chaque personne d'en faire de nouveaux
  depuis `/account/two-factor`, avec le code de son application d'authentification, avant d'en avoir besoin.
  `SELECT COUNT(*) FROM phil_identity_recovery_codes WHERE created_at < '<date de la mise à niveau, en UTC>'` compte
  ceux qui restent.

## Mise à niveau depuis 0.9.0

- `phil_identity_provider_oidc_end_session` reste ouverte avant la deuxième étape : retirez-la de `open_routes` si vous
  l'y aviez inscrite. Avec `phil/terms-bundle`, prenez aussi sa 0.7.0, sans laquelle un compte qui doit un deuxième
  facteur et les conditions est renvoyé sans fin d'une page à l'autre.

## Mise à niveau depuis 0.8

- Avec `phil/audit-bundle` enregistré et son `serializer` réglé, `audit: auto` écrit maintenant les événements des
  comptes dans sa piste, dans le segment `identity`, et la page `/account/activity` s'allume : ni l'un ni l'autre ne se
  faisait avant. Créez la table de la piste avant la mise à niveau : sans elle, une connexion échoue quand son événement
  s'écrit. Les événements d'avant ne sont pas dans la piste. Pour garder les choses comme elles étaient, réglez
  `audit: none` ; pour garder la piste sans la page, `activity.log: none`.
- `secrets.allow_plaintext_secrets` disparaît : retirez-le — les recettes d'avant la 0.9 l'écrivaient sous `when@test`
  dans `config/packages/phil_identity_provider.yaml`, et l'environnement de test ne démarre pas avec lui —, et réglez `secrets.kms_key` (voir [la clé](totp.md)), dans
  l'environnement de test aussi quand il active `totp` ou `oidc`. Lancez ensuite une fois
  `bin/console phil:identity-provider:seal-signing-keys`, juste après la mise à jour : une clé de signature gardée en
  clair ne signe rien d'ici là. Une clé qui était en clair l'est aussi dans les sauvegardes de la base : renouvelez-la,
  par `phil:identity-provider:rotate-keys --now`.
- `ExternalProvider::start()` rend un `ExternalStart`, la réponse et son `state`, et `state()` lit celui que le retour
  rapporte : un fournisseur à vous ajoute les deux. Avec un gabarit à vous pour `external/identities`, faites le lien
  vers la route `phil_identity_provider_external_link_confirm`.
- Les liens qui confirment un changement d'adresse envoyés avant la mise à niveau cessent de fonctionner : la personne
  redemande le changement.
- Une réinitialisation qui vérifie l'adresse pour la première fois retire les clés d'accès, seconds facteurs, identités
  liées, numéro de téléphone, autres adresses et consentements ajoutés avant. Avec un gabarit à vous pour
  `account/reset_done`, montrez `reset.first_proof` quand `first_proof` est vrai, et les nombres de
  `remaining`, les accès qu'un compte déjà vérifié garde. Un `Accounts` que vous construisez vous-même prend
  `SignInMethods`, puis `Oidc\GrantRevocation`.
- `phil_identity_account` gagne `failed_codes`, `codes_locked_until` et `session_generation`, et `phil_identity_token`
  gagne `parent_id`, avec son index : lancez `bin/console doctrine:migrations:diff` et migrez. Aucune ligne ne change.
- `AccountMailer` gagne `sendEmailChangeRequested()`, l'avis envoyé à l'adresse actuelle dès qu'un changement est
  demandé, et `sendCodesLocked()` ; avec des gabarits à vous, ajoutez `email/email_change_requested` et
  `email/codes_locked`. `name` est nul dans tout message à une adresse qui n'est pas vérifiée comme celle du compte.
- `GrantRepository` gagne `exchangedFor()`, `isTokenRevoked()` et `grantedBy()`, et `AccountSessionRepository::purge()`
  garde les sessions fermées depuis la date : un stockage à vous suit.
- Avec `remember_me` ou `http_basic` dans le pare-feu, un compte qui a une application d'authentification est maintenant
  envoyé à la deuxième étape dès la première requête aussi. Avec `remember_me`, donnez à ses `signature_properties`
  `[password, sessionGeneration]` (voir [Se souvenir de moi](sessions.md#se-souvenir-de-moi)).
- Un code ou un jeton d'actualisation d'un client qui n'est pas de première partie est refusé dès que le compte ne
  consent plus à ses portées. Une application qui enregistre elle-même des codes enregistre aussi le consentement.

## Mise à niveau depuis 0.5

- `phil_identity_code` et `phil_identity_token` gagnent la colonne nullable `actors` : lancez
  `bin/console doctrine:migrations:diff` et migrez. Aucune ligne ne change ; un code ou un jeton sans elle ne nomme
  aucun acteur.
- `Tokens::introspect()` renvoie `array<string, mixed>`, son membre `act` étant un objet.

## Mise à niveau depuis 0.4

- `phil_identity_account` gagne la colonne nullable `pending_email` : lancez `bin/console doctrine:migrations:diff` et
  migrez. Aucune ligne ne change.
- Un changement d'adresse depuis la page du compte attend le lien envoyé à la nouvelle adresse, `/confirm-email`, une
  route du module `accounts` ; `Accounts::changeEmail()` garde la nouvelle adresse à part et renvoie si un changement
  attend, et `Accounts::confirmEmailChange()` le fait. Un lien de `/verify-email` envoyé avant la mise à niveau, pour une
  adresse changée tout de suite, continue de fonctionner.
- `AccountMailer` gagne `sendEmailChange()`, le lien envoyé à l'adresse en attente, et `sendEmailChanged()`, l'avis
  envoyé à l'ancienne adresse ; avec des gabarits à vous, ajoutez `email/confirm_email` et `email/email_changed`.
  `AccountSessionRepository` gagne `forAccount()` et `forget()`, et `GrantRepository` gagne `forget()` : une
  implémentation à vous les ajoute.
- Quand `phil/privacy-bundle` est installé, une demande d'effacement efface le compte (voir [Effacement et
  export](accounts.md#effacement-et-export)).
- Avec des clés de signature Ed25519 dans le magasin Doctrine, renommez leur algorithme avant de déployer, puisqu'une
  ligne qui dit encore `EdDSA` ne se charge plus : `UPDATE phil_identity_signing_key SET algorithm = 'Ed25519' WHERE
  algorithm = 'EdDSA'`. Le jeu de clés les publie alors avec `"alg": "Ed25519"`, le nom que portent leurs nouveaux
  jetons ; une partie de confiance dont la bibliothèque fixe l'`alg` d'une clé n'y vérifie plus les jetons signés avant
  avec `EdDSA`, qui expirent dans `oidc.id_token_lifetime` et `oidc.access_token_lifetime`. `oidc.algorithm: EdDSA`
  fonctionne encore.

## Mise à niveau depuis 0.2

- Sur MySQL et MariaDB, les clés des tables prennent la collation binaire : lancez `bin/console doctrine:migrations:diff`,
  lisez l'`ALTER TABLE … MODIFY … CHARACTER SET utf8mb4 COLLATE utf8mb4_bin` qu'elle écrit pour les colonnes listées dans
  [Tables](reference.md#tables), puis migrez. Les lignes que l'ancienne collation prenait pour une seule — `App` et
  `app` — restent deux lignes. PostgreSQL et SQLite n'exigent aucune migration.
- Réglez `public_origin` ou `framework.trusted_hosts`, comme [ci-dessus](#où-mènent-les-liens) : sans l'un ou l'autre,
  l'environnement `prod` ne démarre plus.
- L'inscription est limitée par défaut ; `registration: true` et `registration: false` continuent de fonctionner, et
  `registration: { rate_limit: false }` désactive les limites.
- Avec le module `oidc`, le schéma gagne la table `phil_identity_assertion`, les colonnes `jwks`, `resources`,
  `backchannel_logout_uri` et `sector_identifier` de `phil_identity_client`, et la colonne `audience` de
  `phil_identity_token`, dont `account_id` devient nullable : lancez `bin/console doctrine:migrations:diff` et migrez.
  Chaque nouvelle colonne est nullable ; aucune ligne ne change.
- Un jeton d'actualisation émis dans une session est refusé une fois la session terminée, sa famille révoquée
  (`oidc.refresh_token_bound_to_session`, activée par défaut) ; réglez-la à `false` pour garder l'ancien comportement.
- `TokenController::AUTH_METHODS` a disparu : le document de découverte lit les méthodes dans
  `oidc.client_authentication.methods`. `IssuedToken::accountId()` retourne null pour un jeton de l'octroi
  `client_credentials`, et `GrantRepository` gagne `useAssertion()`, `revokeFamily()` et `isFamilyRevoked()` : une implémentation
  maison les ajoute. `Tokens::bearer()` donne un troisième membre, le client du jeton.
- Les comptes gagnent la table `phil_identity_address`, et `phil_identity_account` les colonnes `email_canonical`
  (unique), `state` et `state_changed_at` à la place de `disabled_at` ; chaque `account_id`, et l'`id` de
  `phil_identity_account`, contient jusqu'à 36 caractères au lieu de 26 fixes. Lancez
  `bin/console doctrine:migrations:diff`, puis complétez la migration qu'elle écrit pour que les lignes gardent leur
  sens, avant que les nouvelles colonnes deviennent obligatoires :

  ```sql
  UPDATE phil_identity_account SET email_canonical = email;
  UPDATE phil_identity_account SET state = 'suspended', state_changed_at = disabled_at WHERE disabled_at IS NOT NULL;
  ```

  Avec `accounts.strip_subaddress`, calculez plutôt `email_canonical` avec l'`EmailCanonicalizer` du bundle, et réglez
  d'abord les comptes qui partagent une boîte de courriel. Les clés d'accès gagnent `attestation_format` et
  `attestation_type`, qui valent `none` par défaut.
- `Account::enable()` prend le moment du changement, comme `disable()` ; `AccountRepository` gagne
  `findByCanonicalEmail()` : une implémentation maison l'ajoute. `Account::register()` et `changeEmail()` prennent la
  forme canonique, en dernier et facultative ; un identifiant contient de 1 à 36 lettres, chiffres et traits d'union.
- `Tokens`, `LogoutTokens` et `MetadataController` prennent une `SigningKeySource` — `SigningKeys` en est une —, et
  `Jws::encode()` prend un `Signer` — `PrivateKey` en est un : le code qui leur passait un `SigningKeys` ou un
  `PrivateKey` continue de fonctionner.
- Avec `links.mode: stored`, le schéma gagne `phil_identity_link_token` : lancez `bin/console doctrine:migrations:diff`
  et migrez. Les liens envoyés avant le changement de mode cessent de fonctionner.
- Avec le module `oidc`, le schéma gagne la table `phil_identity_revoked_family`, les marques des familles de jetons
  révoquées : lancez `bin/console doctrine:migrations:diff` et migrez.
- Chaque colonne d'instant — `expires_at`, `revoked_at`, `created_at` et les autres — prend le type Doctrine
  `datetime_utc_immutable` : les instants sont écrits et lus en UTC, quel que soit le fuseau horaire du processus. Le
  type SQL est le même, donc `doctrine:migrations:diff` n'écrit aucun changement. Une base écrite par des processus
  dont le fuseau horaire n'était pas UTC contient des heures locales : convertissez ces colonnes en UTC une seule
  fois, avant la mise en service de la mise à niveau — par exemple, sur MySQL,
  `UPDATE phil_identity_token SET expires_at = CONVERT_TZ(expires_at, 'America/Toronto', '+00:00')` pour chaque
  colonne d'instant des tables listées dans [Tables](reference.md#tables), avec le fuseau dans lequel les processus
  tournaient. Une base écrite en UTC n'a besoin de rien.
- Les courriels de compte passent par les transports du composant Mailer et les codes par les transports SMS du
  composant Notifier, jamais par Messenger : `MailerAccountMailer` prend les transports et le moteur de rendu du
  corps de Twig au lieu de `MailerInterface`, et le bundle donne à `NotifierSmsSender` un texteur sans bus. Voir
  [Pourquoi les courriels de compte et les SMS ne passent jamais par Messenger](links-and-sms.md#pourquoi-les-courriels-de-compte-et-les-sms-ne-passent-jamais-par-messenger).
- Une assertion de client nomme l'émetteur seul dans son `aud`, sous forme de chaîne (draft-ietf-oauth-rfc7523bis) :
  une assertion destinée au point de terminaison des jetons, ou dont les audiences sont dans un tableau, est refusée
  avec `invalid_client`. Mettez ces clients à jour, ou réglez `oidc.client_authentication.legacy_assertion_audiences:
  true` le temps de les mettre à jour. `ProviderSettings::assertionAudiences()` donne l'émetteur seul tant que cette
  option n'est pas activée.
- Un client enregistré avec `--pkce-optional` envoie un `nonce` avec chaque demande d'autorisation qui ne porte aucun
  défi PKCE ; une demande sans l'un ni l'autre lui revient avec `invalid_request` (RFC 9700, section 2.1.1).
- Les empreintes et vérifications de mots de passe des comptes prennent une place de `password.semaphore`, activé par
  défaut ; écrivez `password: { semaphore: false }` pour garder l'ancien comportement.

## Où mènent les liens

Les liens des courriels ne doivent jamais prendre l'hôte qu'une requête nomme. Réglez l'adresse canonique du site, ou
les hôtes auxquels il répond, ou les deux :

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    public_origin: '%env(APP_PUBLIC_ORIGIN)%'   # https://example.com

# config/packages/framework.yaml
framework:
    trusted_hosts: ['^example\.com$']
```

Dans l'environnement `prod`, le bundle refuse de démarrer quand ni l'un ni l'autre n'est réglé : voir [Où mènent les
liens](accounts.md#où-mènent-les-liens).

## Le pare-feu

Le pare-feu nomme le fournisseur d'utilisateurs et le vérificateur d'utilisateurs du bundle, le formulaire de
connexion de l'application et les authentificateurs des modules activés :

```yaml
# config/packages/security.yaml
security:
    providers:
        accounts:
            id: phil_identity_provider.user_provider
    firewalls:
        main:
            lazy: true
            provider: accounts
            user_checker: phil_identity_provider.user_checker
            form_login:
                login_path: app_login
                check_path: app_login
                enable_csrf: true
            login_link:                       # the module login_link
                check_route: phil_identity_provider_login_link_check
                signature_properties: [userIdentifier, email, passwordChangedAt]
                lifetime: 600
                max_uses: 1
                check_post_only: true         # set by the bundle whatever is written here
            custom_authenticators:
                - Phil\IdentityProviderBundle\Infrastructure\Security\PasskeyAuthenticator     # passkeys
                - Phil\IdentityProviderBundle\Infrastructure\Security\OneTimeCodeAuthenticator # totp
                - Phil\IdentityProviderBundle\Infrastructure\Security\ExternalAuthenticator    # external
            entry_point: form_login
            re_authentication_entry_point: phil_identity_provider.re_authentication_entry_point
            recent_authentication_lifetime: 600
            logout:
                path: app_logout
            login_throttling:
                limiter: phil_identity_provider.login_limiter   # with login_limiter.enabled; else max_attempts: 5
```

`login_throttling` limite les tentatives devant chaque authentificateur : par défaut par adresse et par identifiant et
adresse, et avec le limiteur du bundle aussi par identifiant quelle que soit l'adresse (voir [Limiter les
connexions](accounts.md#limiter-les-connexions), avec ce que `framework.trusted_proxies` doit dire derrière un
mandataire) ; le verrou du bundle compte en plus les échecs de chaque compte. `max_uses` de `login_link` exige un pool
de cache.

## Les routes

```yaml
# config/routes/phil_identity_provider.yaml
phil_identity_provider:
    resource: .
    type: phil_identity_provider
```

Le chargeur déclare seulement les routes des modules activés, listées dans la [Référence](reference.md#routes). Un
préfixe ou un hôte relève de l'application : ajoutez `prefix:` à l'importation. Le document de découverte d'OpenID
Connect doit rester à `/.well-known/openid-configuration` sous l'émetteur.

## Les pages et les recettes du kit

Les pages étendent `@PhilIdentityProvider/layout.html.twig`, ou la mise en page que nomme l'option `layout`, et
dessinent leurs parties avec des recettes du kit PHIL UX, installées dans l'application par le Symfony UX Toolkit ;
rien n'est rendu depuis `vendor/` :

```sh
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install card --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install field --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install input --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

On les trouve sous le sous-répertoire des composants de la configuration `ux_toolkit`,
comme `phil_identity_kit('Field:Label')` les nomme ; dans un environnement où le Toolkit n'est pas activé, répétez-le
dans l'option `kit_subdirectory`. Tout gabarit se remplace par un gabarit de l'application dans
`templates/bundles/PhilIdentityProviderBundle/`.

Les boutons de clés d'accès sont pilotés par le contrôleur Stimulus `passkey` du paquet
`@phil/identity-provider-bundle`, et les signaux au gestionnaire de clés d'accès du navigateur par son contrôleur
`passkey-signal` ; le bundle ajoute le paquet aux chemins d'AssetMapper, et StimulusBundle active les deux depuis
`assets/package.json`.

## La page de connexion

Le formulaire de connexion est celui de l'application. Une page qui offre les clés d'accès inclut le bouton du bundle,
et donne à son champ d'identifiant `autocomplete="username webauthn"` pour que le navigateur propose aussi les clés
d'accès dans sa saisie automatique (voir
[Les clés d'accès dans la saisie automatique](passkeys.md#les-clés-daccès-dans-la-saisie-automatique)) :

```twig
<input name="_username" type="email" autocomplete="username webauthn">
{{ include('@PhilIdentityProvider/passkey/_sign_in.html.twig') }}
<a href="{{ path('phil_identity_provider_login_link') }}">Sign in by email</a>
<a href="{{ path('phil_identity_provider_external_start', {provider: 'google'}) }}">Sign in with Google</a>
```

## La planification

Lancez `phil:identity-provider:rotate-keys` chaque jour quand le fournisseur garde ses clés dans la base de données, et
`phil:identity-provider:purge` chaque jour pour retirer les codes, les jetons et les jetons de lien expirés et les
sessions inactives, par le composant Scheduler ou par un cron. Avec `oidc.signing_keys.automatic_rotation: false`, la
rotation planifiée ne change rien, et un opérateur fait tourner les clés avec `--force`.
