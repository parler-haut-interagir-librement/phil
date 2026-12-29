<!-- phil-dev source-sha256=5aa4e21081597b3b349d7a3304e25f7d37b1373f114da4a745b77fc9976e894d -->
# Modèle de menaces

Ce dont le bundle se défend, comment, et ce qu'il laisse à l'application. Une revue de sécurité par quelqu'un qui n'a pas
écrit le code précède l'utilisation du bundle en production, à partir de cette page et du
[guide du réviseur](security-review.md).

## Actifs

| Actif | Où il se trouve | Ce qui le protège |
|---|---|---|
| Empreintes de mots de passe | `phil_identity_account` | Argon2id ; jamais journalisées, jamais dans un événement. |
| Clés publiques et compteurs des clés d'accès | `phil_identity_passkey` | Publiques par nature ; le compteur doit avancer. |
| Secrets TOTP, empreintes des codes de récupération | `phil_identity_totp`, `phil_identity_recovery_codes` | Secrets toujours chiffrés par le `SecretCipher` (composant KeyManagement), le compte en donnée authentifiée : le module refuse de démarrer sans clé, et un secret en clair n'ouvre aucun code ; codes calculés avec `secret`. |
| Sessions | `phil_identity_session` et la session PHP | Lignes fermées à distance ; Symfony Security migre la session à la connexion. |
| Les clés privées de signature du fournisseur | `phil_identity_signing_key` | La JSON Web Key privée scellée par le `SecretCipher`, liée à son `kid` ; elle ne quitte jamais le serveur. |
| Codes, jetons d'accès et d'actualisation | `phil_identity_code`, `phil_identity_token` | Seuls leur SHA-256 ou leur `jti` sont gardés ; vies courtes ; rotation avec détection de réutilisation. |
| Secrets des clients | `phil_identity_client` | 256 bits aléatoires, gardés sous forme de SHA-256, comparés en temps constant. |
| Le lien entre les personnes et les identités fédérées | `phil_identity_linked` | Jamais fusionné sur une adresse que le fournisseur n'a pas vérifiée. |

## Frontières de confiance

1. **Le navigateur vers les pages du bundle et le point de terminaison d'autorisation.** Tout ce qui est dans une requête,
   un formulaire ou un témoin n'est pas fiable : les paramètres sont bornés (`AuthorizationRequestParser::MAX_PARAMETER`),
   les formulaires portent des jetons CSRF, l'adresse de redirection est vérifiée avant que quoi que ce soit soit renvoyé.
2. **Les clients vers les points de terminaison de jeton, userinfo, révocation et introspection.** Un client est
   authentifié avant que sa requête soit lue ; un jeton porteur est un JSON Web Token dont la signature, l'émetteur et la
   ligne sont tous vérifiés.
3. **Les authentificateurs vers les cérémonies WebAuthn.** CBOR, données d'authentificateur, données du client et clés COSE
   sont lus par les lecteurs bornés de phil/webauthn, avant toute cryptographie.
4. **Le bundle vers `web-token/jwt-library`.** Chaque JSON Web Signature que le fournisseur écrit ou lit passe par la
   bibliothèque : `JWKFactory` crée les clés, `JWSBuilder` signe, `JWSVerifier` vérifie avec un `AlgorithmManager` qui
   contient l'unique algorithme de la clé, `CompactSerializer` lit et écrit la forme compacte. Le bundle borne l'entrée non
   fiable avant que la bibliothèque la voie (voir « Falsification de jeton » plus bas) et n'enregistre ni `none` ni aucun
   algorithme HMAC.
5. **Le bundle vers OpenSSL et libsodium.** La bibliothèque signe avec OpenSSL (RS256, ES256) et libsodium (Ed25519) ; les
   signatures des clés d'accès sont vérifiées par `Domain\WebAuthn\PublicKey` sur les mêmes extensions.
6. **Le bundle vers la base de données et le composant KeyManagement.** La base de données est fiable pour l'intégrité,
   pas pour le secret de ce que le `SecretCipher` scelle.

## Attaques sur les identifiants

| Menace | Défense |
|---|---|
| Deviner des mots de passe en ligne | Le `login_throttling` du pare-feu par adresse et par identifiant et adresse ; avec `login_limiter`, aussi par identifiant quelle que soit l'adresse, contre les essais répartis sur beaucoup d'adresses ; le verrou progressif par compte, compté sous un verrou de sa ligne et vérifié avant le mot de passe, refusé comme un mauvais mot de passe le serait ; les clés d'accès connectent quand même un compte verrouillé. |
| Retenir les connexions d'un compte | Le compte par identifiant et le verrou progressif peuvent être dépensés par quiconque connaît une adresse ; le verrou refuse seulement le mot de passe, le compte dure son intervalle, et `login_limiter.account_max_attempts` reste bien au-dessus des autres limites. `lockout: false` retire le verrou et laisse les essais à `login_limiter`, qui refuse des tentatives, non le compte. |
| Choisir sa propre adresse | Les adresses comptées sont celles que voit Symfony : `framework.trusted_proxies` et `framework.trusted_headers` nomment les seuls mandataires, de sorte qu'aucun client ne règle son adresse par un en-tête. |
| Mots de passe faibles ou divulgués | `phil/passwords` : estimateur de force avec les données propres au compte comme premières hypothèses ; Pwned Passwords par k-anonymat quand il est activé. |
| Base de données de mots de passe volée | Argon2id ; aucun mot de passe dans un journal, un message ou un événement. |
| Hameçonnage | Clés d'accès : le navigateur ne signe que pour la partie de confiance ; origines vérifiées. |
| Code TOTP rejoué | Le compteur accepté est conservé, relu et retenu avant d'être enregistré ; un code ne se vérifie qu'une fois, même présenté par deux requêtes en même temps. |
| Authentificateur cloné | Le compteur de signature doit avancer quand l'authentificateur en tient un. |
| Réponses d'authentificateur malformées | Lecteur CBOR borné : profondeur, éléments et longueurs vérifiés avant l'allocation ; soumis au fuzzing. |
| Énumération de comptes | L'inscription, la réinitialisation du mot de passe et les liens de connexion répondent la même chose pour les adresses connues et inconnues ; la limite d'inscription par adresse compte pareillement les adresses connues et inconnues. Une connexion par mot de passe avec une adresse inconnue et une inscription avec une adresse connue hachent le mot de passe comme l'autre cas, de sorte qu'elles prennent autant de temps. Les courriels, la recherche et la signature d'une réinitialisation ou d'un lien de connexion, et toute une inscription sauf ses vérifications — la ligne du nouveau compte comprise — attendent que la réponse soit partie (`kernel.terminate`), de sorte que les formulaires de réinitialisation, de lien de connexion et d'inscription répondent dans le même temps à une adresse connue et à une adresse inconnue. Un compte verrouillé ou désactivé fait vérifier son empreinte gardée avant d'être refusé, avec le message d'un mauvais mot de passe ; une invitation à la clé d'accès, la même pour tous, se tient là où le message du verrou la suggérait. |
| Un lien qui mène à un autre hôte | Les liens des courriels sont construits sur `public_origin`, jamais sur l'en-tête `Host` de la requête ; sans lui, `framework.trusted_hosts` refuse un hôte falsifié, et dans l'environnement `prod` le bundle refuse de démarrer quand ni l'un ni l'autre n'est réglé. |
| Inscription en masse | Par défaut, l'inscription est comptée par adresse de client et par adresse saisie, et un seul courriel de vérification va à une adresse à chaque `resend_delay`. |
| Deviner le code de la deuxième étape | Les codes faux sont comptés sur le compte, sous un verrou de sa ligne et avant que le code soit vérifié : se reconnecter, depuis une autre session ou un autre réseau, ne commence pas un nouveau compte. À partir du dixième de suite (`totp.lockout`), aucun code n'est lu pendant une attente qui double jusqu'à une heure, et la personne est avertie par courriel ; seul un code juste efface le compte, jamais le mot de passe. Une clé d'accès connecte encore. Cinq codes faux de suite ferment aussi la session. Qui connaît le mot de passe peut ainsi retenir les codes : un nouveau mot de passe l'écarte. |
| Liens réutilisés | Liens signés sur les propriétés qu'ils changent — l'adresse et sa vérification pour un lien de vérification ; l'adresse, l'empreinte du mot de passe et sa date pour un lien de réinitialisation ; l'adresse, celle qui attend et la date du mot de passe pour un changement d'adresse —, de sorte que chacun ne fonctionne qu'une fois sans rien stocker ; un lien de réinitialisation pose son mot de passe sous un verrou de la ligne du compte, de sorte que deux requêtes au même moment ne peuvent pas toutes deux s'en servir. Avec `links.mode: stored`, chaque lien a aussi un jeton conservé sous forme d'empreinte à clé, servi une fois par une suppression comptée et révocable ; une copie de la table n'ouvre aucun compte. |
| Une adresse de connexion que personne ne lit | Une nouvelle adresse attend dans `pending_email` jusqu'à ce que le lien qui lui est envoyé soit suivi : d'ici là, le compte se connecte, et reçoit ses liens de réinitialisation, à l'ancienne, et le gestionnaire de clés d'accès reçoit l'adresse en usage. Une fois le changement fait, l'ancienne adresse en est avertie. Le changement exige une preuve récente de la méthode la plus forte (`PHIL_STEP_UP`). |
| Deux comptes pour une boîte de courriel | La forme canonique de l'adresse de connexion est unique ; avec `accounts.strip_subaddress`, `ana+x@` et `ana@` sont une seule boîte. |
| Un authentificateur d'une marque que le site refuse | Avec une transmission d'attestation, une déclaration `packed` est vérifiée jusqu'aux racines de confiance ; la politique refuse des marques, des attestations sous `trusted`, ou des clés d'accès synchronisées. Sans `require_trusted`, un AAGUID est ce que l'authentificateur prétend. |
| Un lien ou un code lu dans une file de messages | Les liens de vérification, de réinitialisation et de connexion et les codes envoyés par message texte sont remis aux transports de courriel et de SMS dans le processus de la requête — les courriels une fois sa réponse partie —, jamais à Messenger : aucune file, aucun transport des échecs, aucune sauvegarde ne les contient. Les courriels désactivent le suivi des ouvertures et des clics du fournisseur. Voir [Pourquoi les courriels de compte et les SMS ne passent jamais par Messenger](links-and-sms.md#pourquoi-les-courriels-de-compte-et-les-sms-ne-passent-jamais-par-messenger). |
| Un lien ouvert par un analyseur de courriel | `/verify-email` et `/confirm-email` affichent seulement une page qui demande de confirmer ; l'adresse est vérifiée, ou le changement fait, par le formulaire qu'elle envoie, avec un jeton CSRF. Un lien de connexion n'est consommé que par POST : le bundle active `check_post_only` sur son authentificateur, et suivre le lien affiche une page dont le bouton l'envoie, de sorte qu'un analyseur qui le suit ne brûle pas son usage unique et ne reçoit pas la session. Ce formulaire porte un jeton CSRF de la session, vérifié avant que le lien soit consommé : un autre site ne peut pas connecter un visiteur à son propre compte. |

## Attaques sur les sessions

| Menace | Défense |
|---|---|
| Fixation de session | Symfony Security migre la session à la connexion. |
| Un appareil volé | Les sessions fermées depuis un autre appareil prennent effet à la requête suivante ; les jetons émis dedans sont révoqués, puis la session fermée, dans une seule transaction. Les cookies « se souvenir de moi » du compte finissent avec elles quand le pare-feu les signe sur `sessionGeneration` (voir [Se souvenir de moi](sessions.md#se-souvenir-de-moi)) ; sinon, un cookie copié reconnecte. |
| Un témoin de session volé employé plus tard | Une session se ferme après `sessions.idle_timeout` secondes sans requête (deux heures par défaut) et `sessions.max_age` secondes après son ouverture (douze heures par défaut), avec ses jetons. |
| Une session au-delà de ses bornes gardée vivante par l'actualisation | Un jeton de rafraîchissement lié à une session la touche : au-delà de `sessions.idle_timeout` ou de `sessions.max_age`, l'actualisation ferme la session, révoque ses jetons et est refusée, même si son navigateur ne revient jamais ; aucun jeton de rafraîchissement d'une session n'expire après `sessions.max_age`. Une actualisation compte comme l'activité de la session : un client utilisé la garde ouverte jusqu'à `sessions.max_age`, jamais au-delà. |
| Quelqu'un qui a inscrit avant elle l'adresse d'une autre personne | Il peut demander un changement d'adresse, ou ajouter une clé d'accès, un second facteur ou une identité liée, avant que la personne réinitialise le mot de passe. Un nouveau mot de passe abandonne le changement en attente et met fin à son lien ; une réinitialisation qui prouve l'adresse pour la première fois retire tous les autres accès, dans la même transaction. Un compte déjà vérifié garde ses autres accès : la page les liste après la réinitialisation. |
| Une session volée après un changement de mot de passe | Un mot de passe nouveau ou réinitialisé ferme les autres sessions et leurs jetons ; `AccountUser::isEqualTo()` compare l'empreinte du mot de passe, de sorte qu'une session ouverte avant le changement prend fin à sa requête suivante. |
| Une session ouverte depuis longtemps utilisée pour une action sensible | `PHIL_STEP_UP` demande une preuve récente de la méthode la plus forte. |
| Une session mémorisée qui répond à `max_age` | Une session qui ne détient aucune preuve, comme celle que restaure `remember_me`, s'ouvre de nouveau quand un client demande `max_age`. |
| Un deuxième facteur contourné | La deuxième étape est imposée à chaque requête jusqu'à ce qu'une preuve forte soit sur le jeton ; seules les routes nommées exactement restent ouvertes — le défi, son code, la connexion par clé d'accès, la déconnexion d'OpenID Connect et `open_routes` —, aucun préfixe. Une requête qui connecte d'elle-même, par un cookie « se souvenir de moi » ou par HTTP Basic, est envoyée au défi dès cette connexion ; et le fournisseur ne donne aucun code à un compte qui a une application et dont la session n'a prouvé aucun second facteur. |
| Falsification de requête inter-sites | Chaque formulaire et chaque requête de script porte un jeton CSRF ; la déconnexion depuis un lien demande de confirmer. Une identité fédérée n'est liée à un compte connecté que par le formulaire de la page du compte, après une preuve récente. |

## Attaques sur le fournisseur

| Menace | Défense |
|---|---|
| Redirection ouverte, vol de code par une adresse de redirection | Correspondance exacte avec une adresse enregistrée, lue par `phil/url` ; erreurs sur le client montrées, non redirigées. |
| Interception ou injection de code | PKCE S256 exigé de chaque client public et, par défaut, de chaque client confidentiel ; un code émis sans défi refuse un vérificateur au point de terminaison de jeton (RFC 9700, section 2.1.1) ; codes hachés, de courte durée, utilisés une fois, la réutilisation révoquant la famille. |
| Vol de jeton d'actualisation | Rotation par une seule écriture conditionnelle, avec détection de réutilisation qui révoque la famille, même entre deux requêtes simultanées ; un jeton de rafraîchissement lié à sa session par défaut, refusé une fois la session terminée. Voir [Familles de jetons](#familles-de-jetons). |
| Usurpation d'un client par un secret volé | `private_key_jwt` : le client garde une clé privée que le fournisseur ne voit jamais ; `oidc.client_authentication.methods` peut refuser tout à fait les secrets. |
| Une assertion de client rejouée | `jti` enregistré jusqu'à l'expiration de l'assertion, le décalage ajouté, sous une clé qui refuse la seconde de deux requêtes simultanées ; `exp` obligatoire et au plus `assertion_max_lifetime` devant ; `aud` l'émetteur seul, sous forme de chaîne (draft-ietf-oauth-rfc7523bis), le point de terminaison des jetons et la forme en tableau seulement derrière `legacy_assertion_audiences`, jamais une adresse construite à partir de l'en-tête `Host`. |
| Un jeton employé à une autre ressource | Un jeton nomme sa ressource dans `aud`, une ressource que le client a enregistrée ; userinfo refuse un jeton d'une autre audience et tout jeton de l'octroi `client_credentials`. |
| Falsification de jeton | Signatures asymétriques seulement — RS256, ES256, Ed25519. Avant la bibliothèque : un jeton d'au plus `Jws::MAX_LENGTH` octets, trois parties, un en-tête et des revendications qui sont des objets JSON de profondeur bornée, un en-tête qui nomme un algorithme et un `kid`, ni `crit` ni `b64`. Ensuite le `kid` doit nommer une clé publiée, l'algorithme de l'en-tête doit être l'`alg` propre à la clé (`EdDSA`, le nom que la RFC 9864 déprécie, lu comme `Ed25519` des deux côtés), et la bibliothèque vérifie avec cet algorithme seul : `none`, HMAC et la confusion d'algorithmes sont refusés. |
| Clés trop faibles ou d'un mauvais genre | Nouvelles clés : RSA de 3072 bits, P-256, Ed25519, créées par `JWKFactory`. Une clé relue du magasin doit correspondre au type et à la courbe de son algorithme et contenir tous ses membres privés ; un module RSA de moins de 2048 bits est refusé. |
| Objets de requête | Non acceptés : `request` et `request_uri` sont refusés avec `request_not_supported` et `request_uri_not_supported` avant que quoi que ce soit les lise. Le seul JSON Web Token qu'un client envoie est une assertion de client, bornée comme chaque jeton avant que la bibliothèque la voie, et vérifiée seulement avec une clé publique que le client a enregistrée. |
| Confusion entre fournisseurs | L'émetteur dans la réponse d'autorisation (RFC 9207). |
| Plusieurs clés actives à la fois | La première clé et chaque rotation sous un seul verrou partagé ; les clés actives ou en attente en trop réglées à chaque lecture. |
| Une clé privée de signature copiée du serveur | Les clés de la base de données sont scellées sous `secrets.kms_key`, les fichiers de clés peuvent l'être aussi, et la source `service` garde la clé dans un module de sécurité matériel qui ne fait que signer. Une clé chargée reste dans la mémoire du processus, comme toute clé qui signe. |
| Compromission de clé | Rotation avec publication avant l'emploi ; `rotate-keys --now` ; clés privées scellées par le composant KeyManagement quand il est configuré. |
| Un client qui lit les jetons d'un autre | L'introspection et la révocation ne répondent que pour les jetons du client qui demande. |
| Un compte désactivé qui garde son accès | L'introspection répond `active: false` pour les jetons d'un compte désactivé, comme userinfo les refuse. |
| Une délégation qui survit à sa fin, ou un compte qui agit par une longue chaîne | Les acteurs d'un code ou d'un jeton sont gardés avec lui et vérifiés de nouveau à chaque échange, actualisation, introspection et requête userinfo : un acteur désactivé, une délégation que le service `Delegations` de l'application ne permet plus, un compte nommé deux fois ou plus d'acteurs que `oidc.actor_chain_limit` (1 par défaut), et le jeton est refusé, une actualisation révoquant sa famille. Sans service `Delegations`, un jeton qui nomme des acteurs est refusé. La revendication `act` nomme chaque acteur par son `sub` pour le client, jamais par son identifiant interne avec des sujets opaques. Le compte représenté doit avoir consenti lui-même au client ; l'effacement d'un acteur supprime les codes et les jetons qui le nomment. |
| Un jeton échangé pour aller plus loin qu'il n'a été donné | `oidc.token_exchange` est éteint par défaut. Allumé, seul un client confidentiel échange, seulement un jeton émis pour lui ou pour une de ses ressources, pour une de ses propres ressources, sans plus de portées ni de durée ; le nouveau jeton partage la famille et la session de celui échangé, si bien que révoquer ou fermer l'un met fin aux deux. Un jeton d'acteur est vérifié comme une délégation. |
| Un client désactivé qui garde son accès | Un client désactivé ne peut pas s'authentifier aux points de jeton, de révocation et d'introspection, et userinfo refuse les jetons qui lui ont été émis. |
| Un client resté connecté après la fin de la session | Avec `oidc.backchannel_logout`, chaque client à qui la session a émis des jetons reçoit un jeton de déconnexion signé, réessayé par Messenger jusqu'à ce qu'il réponde ; le message ne porte que des identifiants, et le jeton est signé à l'envoi. |
| Une adresse de déconnexion employée pour atteindre le réseau du fournisseur | L'adresse est enregistrée par la console, `https` et lue par `phil/url` ; aucune redirection n'est suivie, et chaque tentative est bornée par `oidc.backchannel_logout.timeout`. |
| Un client qui demande un sélecteur de compte | Le fournisseur n'en affiche aucun : `prompt=select_account` est refusé avec `invalid_request` et n'est pas dans le document de découverte, de sorte qu'aucun client ne prend le compte courant pour un compte choisi. |

## Familles de jetons

Une famille est l'ensemble des jetons émis à partir d'un même code d'autorisation, chaque renouvellement de son jeton
d'actualisation compris. C'est l'unité que le fournisseur révoque quand il voit le signe d'un vol.

| Menace | Défense |
|---|---|
| Un jeton d'actualisation volé employé après que le client l'a renouvelé | Le jeton renouvelé présenté de nouveau révoque la famille — les jetons du voleur et ceux du client —, et `identity.oidc.token_reuse` est journalisé avec la famille. |
| Un jeton d'actualisation volé employé avant le client | L'actualisation du voleur renouvelle le jeton ; la prochaine actualisation du client présente le jeton renouvelé et révoque la famille, avec les nouveaux jetons du voleur. Le voleur garde un jeton d'accès jusqu'à son expiration, `oidc.access_token_lifetime`. |
| Deux actualisations qui se disputent le renouvellement d'un jeton | Un seul `UPDATE` conditionnel nomme l'unique gagnante ; l'autre est une réutilisation. Les tests jouent deux requêtes entrelacées et deux connexions à la base de données. |
| Un code ou un jeton d'actualisation présenté de nouveau pendant que la gagnante émet ses jetons | La famille est marquée révoquée (`phil_identity_revoked_family`) avant que ses jetons le soient, et la requête qui émet des jetons lit la marque une fois qu'elle les a enregistrés : quelle que soit celle des deux qui écrit la première, les jetons de la gagnante sont révoqués avec la famille et la gagnante est refusée. Aucun verrou n'est pris. Les tests jouent la seconde requête entre l'utilisation de l'octroi et l'enregistrement des jetons, sur chaque magasin. |
| Une famille qui survit à la fin de sa session | La fermeture de la session révoque les jetons émis en elle ; un jeton d'actualisation d'une session fermée, purgée ou trop vieille est refusé et révoque sa famille. |
| Une famille révoquée rejouée | Un jeton d'actualisation révoqué n'est jamais actif de nouveau : un rejeu est refusé, sans nouvelle famille. |

## Liaison de comptes

Une identité externe ne fusionne jamais dans un compte sur une adresse que son fournisseur n'a pas vérifiée ; sur une
adresse vérifiée, seulement quand l'option est activée et que le compte l'a vérifiée aussi. Délier conserve une façon de
se connecter.

## Vie privée

Le bundle ne garde aucune adresse de connexion, seulement un nom d'appareil grossier, aucun jeton d'un fournisseur
fédéré. Avec `oidc.subject.type: pairwise`, des clients de secteurs différents reçoivent des sujets différents pour un
même compte et ne peuvent pas rapprocher leurs personnes par lui ; avec `public`, l'identifiant interne ne quitte jamais
le fournisseur. Ses événements et ses lignes d'audit portent des identifiants, jamais une adresse, un nom, un code ou un
secret.

`AccountErasure`, confié à `phil/privacy-bundle` quand il est installé, remet ce que le bundle garde d'un compte, jamais
un secret, et l'efface : sessions fermées avec la déconnexion par canal arrière, jetons révoqués et supprimés, clés
d'accès, seconds facteurs, identités liées, adresses et consentements supprimés, et le compte vidé — fermé, son adresse
remplacée par une adresse sous `erased.invalid` —, sa ligne et son identifiant gardés pour le journal et les autres
bundles (voir [Effacement et export](accounts.md#effacement-et-export)).

## Ce que l'application garde

Les limites de débit du pare-feu, la sécurité du transport (HTTPS, HSTS, témoins sécurisés), les en-têtes de sécurité,
le coffre à secrets qui détient `secret`, les contrôles d'accès de la base de données, les sauvegardes et la durée
pendant laquelle elles gardent un compte effacé, l'effacement de ce que la piste d'audit et ses propres tables gardent
d'une personne, et la revue de ses propres gabarits quand elle remplace ceux du bundle.

## Risques ouverts

| Risque | Pourquoi il reste | Ce qui le réduit |
|---|---|---|
| Un client confidentiel enregistré avec `--pkce-optional` | Le profil Basic d'OpenID Connect permet à un client confidentiel de se passer de PKCE, et la suite de conformité joue un tel client. | Désactivé par défaut ; un tel client envoie un `nonce` avec chaque demande sans défi, refusée autrement (RFC 9700, section 2.1.1), que le jeton d'identité rapporte ; un client public ne peut jamais s'en passer. |
| Des secrets écrits avant la clé | Régler `secrets.kms_key` chiffre ce qui est écrit à partir de là. Un secret TOTP en clair n'ouvre aucun code, et une clé de signature en clair ne signe rien : quiconque pourrait écrire la ligne les aurait choisis. | Lancez `phil:identity-provider:seal-totp-secrets` et `phil:identity-provider:seal-signing-keys` juste après la mise à jour, qui les chiffrent ; les sauvegardes prises avant contiennent encore les clés de signature en clair, alors faites-les tourner (`rotate-keys --now`, puis attendez `oidc.retired_key_retention`). |
| Le coût de RS256 | La bibliothèque reconstruit le PEM d'une clé RSA à chaque signature : quelques millisecondes par signature RS256, contre bien moins d'une milliseconde pour ES256 ou Ed25519 (`tests/Benchmark/JwsBench.php`). Un déluge de requêtes de jeton coûte plus de temps de processeur avec RS256. | Les limites de débit du pare-feu sur le point de terminaison de jeton ; `oidc.algorithm: ES256` ou `Ed25519` quand les clients les prennent en charge. |
| `web-token/jwt-library` elle-même | Une faille de la bibliothèque est une faille du fournisseur. | Une seule bibliothèque maintenue ; sa version suit les avis de sécurité (`composer deps:audit`) ; l'entrée non fiable est bornée avant elle. |
| Des jetons de rafraîchissement qui survivent à la session | Avec `oidc.refresh_token_bound_to_session: false`, ou sans le module `sessions`, un jeton de rafraîchissement dure `oidc.refresh_token_lifetime` quoi qu'il advienne de sa session ; un jeton émis sans session le fait toujours. | Activé par défaut : la fin de la session refuse ses jetons de rafraîchissement et révoque leur famille ; `sessions.max_age`, et `oidc.session_max_age` quand il est défini, les bornent après l'ouverture de la session, et une actualisation au-delà de `sessions.idle_timeout` ou de `sessions.max_age` ferme la session. |
| La gagnante de deux échanges ou actualisations simultanés perd ses jetons | La seconde de deux requêtes qui présentent un même code ou un même jeton d'actualisation est refusée comme une réutilisation et révoque la famille ; les jetons de la gagnante sont révoqués avec elle et la gagnante est refusée aussi, quelle que soit celle des deux qui écrit la première : un client qui s'actualise deux fois à la fois déconnecte sa personne. Il n'y a aucun délai de grâce (RFC 9700, section 4.14.2). | Le côté sûr de la course : un jeton volé ne peut pas gagner en silence ; la réutilisation est journalisée comme `identity.oidc.token_reuse`. Un client s'actualise une fois à la fois. |
| Une actualisation qui échoue après sa rotation déconnecte sa personne | `Tokens::refresh()` fait d'abord tourner le jeton de rafraîchissement présenté par son écriture conditionnelle, puis émet les nouveaux jetons. Quand l'émission échoue entre les deux (la clé de signature hors d'atteinte derrière son service de gestion de clés, la base de données en panne), l'ancien jeton est déjà dépensé et rien n'est émis : le nouvel essai du client avec lui se lit comme une réutilisation, révoque la famille et journalise `identity.oidc.token_reuse`, et la personne se reconnecte. Mettre la rotation et l'émission dans une même transaction garderait l'ancien jeton valide, mais tiendrait la ligne du jeton verrouillée pendant qu'un service de gestion de clés ou un HSM distant signe, ce qui ferait attendre les autres requêtes. | L'échec est fermé : rien n'est accordé à personne, et la détection de réutilisation reste une seule écriture conditionnelle. Les tests jouent une clé de signature hors d'atteinte après la rotation (`RefreshIssuanceFailureTest`). |
| Des assertions de client sur plusieurs serveurs | Un magasin d'assertions utilisées local à chaque serveur accepterait une assertion une fois par serveur. | `phil_identity_assertion` vit dans la base de données du fournisseur, partagée comme les jetons. |
| Un changement d'adresse fait par qui détient la session | Qui détient une session et passe la réauthentification peut confirmer une nouvelle adresse qu'il lit : une fois le changement fait, les liens de réinitialisation y vont. | L'ancienne adresse en est avertie aussitôt, avec l'adresse désormais en usage ; la réauthentification redemande la méthode la plus forte. Un nouveau mot de passe, posé avant que le lien soit suivi, abandonne le changement. Le bundle n'offre aucun lien d'annulation : la personne communique avec le site. |
| La certification | La suite s'exécute en local ; la certification par l'OpenID Foundation exige un fournisseur à une adresse publique. | Faite avant l'utilisation du fournisseur en production ; voir [Conformité OpenID](openid-conformance.md). |

## La revue avant la production

Le réviseur suit le [guide du réviseur](security-review.md) : le code de `Application\Jose`, `Domain\WebAuthn`,
`Domain\Oidc`, `Application\Oidc`, `Infrastructure\Security` et `Infrastructure\Http\Oidc` à partir de cette page, les
tests, les cibles de fuzzing et la [suite de conformité OpenID](openid-conformance.md), et il dépose en privé ce qu'il
trouve, comme l'explique la [politique de sécurité](../../SECURITY.md).
