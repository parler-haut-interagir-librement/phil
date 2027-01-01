<!-- phil-dev source-sha256=8a8e40c657f9ac561f2c6fef775b48286fe1fde820ebeccb992726a6d911fd99 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/standard-webhooks` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- La documentation demande une paire de clés `v1a` par récepteur, ou une `audience`, et dit que Standard Webhooks 1.4.0
  déprécie `v1a`.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un entier de `data` au-delà de 64 bits est lu comme le texte de ses chiffres. Il devenait un nombre à virgule, et deux
  références différentes pouvaient être égales.

## 0.2.0-alpha - 2026-12-16

### Ajouté

- `VerifiedWebhook` garde la `?SignatureList $signatures` avec laquelle il a été reçu, quatrième argument de son
  constructeur, et `isSignedByAnyOf(iterable $keys)` dit si l'une de ces clés l'a signé : un récepteur que partagent
  plusieurs expéditeurs vérifie que l'expéditeur nommé par la charge utile a signé la livraison. Un `VerifiedWebhook`
  construit sans ses signatures n'est signé par aucune clé.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- Les en-têtes et les horodatages : `WebhookId` avec `generate()`, `WebhookTimestamp`, `Tolerance`, `WebhookHeaders`.
  `WebhookTimestamp::fromHeader()` montre un en-tête refusé par `InvalidWebhookValue::shown()`, coupé à 32 octets et
  avec les octets de contrôle, les guillemets, les barres obliques inverses et les octets non ASCII échappés, jamais la
  valeur non vérifiée en entier.
- Les en-têtes de signature : `Signature`, `SignatureList`.
- L'enveloppe : `Envelope`, `VerifiedWebhook`.
- Les clés : les interfaces `SigningKey` et `VerificationKey` ; `Ed25519SecretKey`, `Ed25519PublicKey`, `HmacSecret` —
  testées d'après le vecteur de la RFC 8032 (Ed25519) et le vecteur `v1` de Standard Webhooks (HMAC) — et `Keys`, qui
  lit une clé d'après son préfixe.
- La signature et la vérification : `Signer`, `Verifier`, `SignedContent`, `Scheme`, `Base64`.
  `HmacSecret::verifiesAny()` calcule le HMAC une fois pour toute une liste de signatures, et `Verifier` l'emploie pour
  chaque clé HMAC.
- La réception : `WebhookReceiver`.
- Les clés de confiance : le port `VerificationKeyProvider` et `FixedKeys`, dont `fromStrings()` garde les clés hors
  d'une trace d'appels.
- Le dédoublonnage : le port `ProcessedWebhookRepository`.
- Les exceptions sous `Exception\` : `WebhookException`, `InvalidWebhookValue`, `WebhookRejected`, `RejectionReason`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
