<!-- phil-dev source-sha256=e9247b66e7d7c555d33d914fc5c3d88eaa8659dc06fdb12885ec3d228aed1be2 -->
# Application d'authentification et codes de récupération

## L'application d'authentification

Le module `totp` permet à un compte d'ajouter une application d'authentification, qui calcule des mots de passe à usage
unique fondés sur le temps (RFC 6238) : HMAC-SHA-1 du nombre de périodes de 30 secondes depuis l'époque, six chiffres.

`/account/two-factor`, après une preuve récente, génère un secret de 160 bits et montre son adresse `otpauth://` — le
lien qu'ouvre une application du même appareil, le contenu d'un code QR — ainsi que le secret en base32 pour le saisir à
la main. Le secret est toujours chiffré par le composant KeyManagement sous `secrets.kms_key`, le compte lié à lui comme
donnée authentifiée additionnelle : le module refuse de démarrer sans la clé.
Il ne compte pour rien tant qu'un premier code ne l'a pas confirmé. Un code est accepté dans les `totp.window` périodes
avant et après la période courante, et une seule fois : le compteur qu'il a trouvé est conservé, et le même code, ou un
plus ancien, ne se vérifie plus jamais. Chaque compteur de la fenêtre est calculé, de sorte que le temps pris ne dit
rien de celui qui a correspondu. Le compteur est relu, et retenu, avant d'être enregistré : de deux requêtes qui
présentent le même code en même temps, une seule est acceptée.

## Secrets gardés en clair par une version antérieure

Avant la 0.8, `secrets.allow_plaintext_secrets: true` gardait les secrets en clair. Un tel secret n'ouvre plus aucun
code, puisque quiconque pourrait écrire la ligne choisirait les codes : une fois `secrets.kms_key` réglé, lancez
`bin/console phil:identity-provider:seal-totp-secrets` juste après la mise à jour, qui les chiffre, chacun relu et
retenu pour qu'un enrôlement entre-temps reste tel quel. Un second passage ne trouve plus rien. D'ici là, les comptes
concernés se connectent avec un code de récupération ou une clé d'accès.

La clé vient du composant KeyManagement, par exemple une clé locale gardée dans le coffre de secrets :

```yaml
# config/packages/key_management.yaml, the key made by
#   php -r 'echo sodium_bin2base64(sodium_crypto_aead_xchacha20poly1305_ietf_keygen(), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);'
# and kept by bin/console secrets:set IDENTITY_KMS_KEY
key_management: 'sodium://?keys[identity]=%env(IDENTITY_KMS_KEY)%'

# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    secrets: { kms_key: identity }
```

## Codes de récupération

Avec le module `recovery_codes`, confirmer l'application génère dix codes de dix caractères tirés d'un alphabet sans
caractères qui se ressemblent, affichés une seule fois sous la forme `XXXXX-XXXXX`. Ils sont conservés sous forme de
HMAC-SHA-256 sous une clé dérivée de `secret` ; un code est lu sans tenir compte de la casse, des espaces ni des
tirets, comparé en temps constant, et utilisé une seule fois — une seule fois même par deux requêtes simultanées, les
codes étant relus et retenus avant d'en rayer un. De nouveaux codes remplacent les anciens. Désactiver
l'application les retire.

## La deuxième étape

Quand un compte a une application d'authentification confirmée, `SecondFactorListener` envoie chaque requête à
`/two-factor` jusqu'à ce que le jeton détienne une preuve forte — `otp`, `sms`, `hwk`, `swk` ou `mfa` —, quelle qu'ait
été la première méthode : un mot de passe, un lien de connexion, un fournisseur fédéré. La page du défi offre un code de
l'application, un code de récupération et une clé d'accès du compte. `OneTimeCodeAuthenticator` prend le code,
authentifie de nouveau le même compte avec la preuve `otp`, que Symfony Security 8.2 ajoute aux preuves que le jeton
détient déjà, et envoie la personne là où elle allait. Seules les routes nommées exactement restent joignables — le
défi, le code qu'il envoie, la connexion par clé d'accès, la déconnexion que demande un client OpenID Connect et celles
de `open_routes` comme la route de déconnexion —, de sorte que la personne peut se déconnecter ; aucun préfixe n'ouvre
une route, pas même le trait de soulignement de celles du profileur, qu'une application inscrit dans `open_routes` en
développement si elle veut la barre d'outils.

L'écouteur passe à la priorité 6, avant les étapes que d'autres paquets exigent d'un membre : la page d'acceptation de
`phil/terms-bundle`, à partir de la 0.7.0, vient après le deuxième facteur. Un écouteur de l'application qui envoie la
personne vers une page à lui passe sous 6 et laisse tranquilles les `SecondFactorListener::OPEN_ROUTES` ; sinon, les deux
se renvoient la personne sans fin.

Une requête qui connecte d'elle-même, par un cookie « se souvenir de moi » ou par HTTP Basic, est envoyée au défi
aussitôt, avant la page demandée. HTTP Basic sans session ne passe jamais la deuxième étape : gardez-le pour les comptes
sans application.

Les codes faux sont comptés sur le compte, quels que soient la session et le réseau, et le mot de passe n'efface pas le
compte. À partir de `totp.lockout.threshold` de suite, 10 par défaut, aucun code de l'application ni code de
récupération n'est lu pendant `totp.lockout.base` secondes, une minute, une attente qui double à chaque nouveau code
faux jusqu'à `totp.lockout.max`, une heure. La première attente envoie un courriel, `AccountMailer::sendCodesLocked()` :
quelqu'un qui connaît le mot de passe essaie. Un code juste efface le compte ; une clé d'accès connecte pendant ce
temps. `identity.second_factor.failed` et `identity.second_factor.locked` sont journalisés.

Le `login_throttling` du pare-feu s'applique à `OneTimeCodeAuthenticator` comme à n'importe quel authentificateur.
