<!-- phil-dev source-sha256=4d33f316a45e76f77817e8c087cb4da45bc7efc56b86fd6bdb47f545eb5f9e62 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sms-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-09

### Ajouté

- `SmsSender` : `send()` par le texter de `symfony/notifier`, vers le numéro en E.164, après ses vérifications — un
  texto en UTF-8 qui dit quelque chose et ne prend pas plus de `max_segments` segments, un numéro d'un plan de
  numérotation, mobile sauf si `require_mobile` vaut `false`, un destinataire qui n'a pas retiré son consentement ;
  `preview()` compte les segments.
- `Segments` et `SegmentCount` : GSM-7 en 160 et 153 septets, UCS-2 en 70 et 67 unités de code, les caractères
  d'extension et les paires de substitution comptés deux et jamais coupés, les caractères qui ont fait passer un texto
  en UCS-2 nommés, et l'avertissement quand un seul caractère l'a fait ; `Encoding`.
- `SmsReceiver` : STOP, START et HELP lus à la réception, en anglais et en français (`Keyword`), le consentement retiré
  aussitôt avec le message en preuve, redonné, une réponse par mot-clé ; `InboundSms`.
- `Consents` : le consentement de chaque numéro, chaque changement enregistré avec son instant, sa source et sa preuve ;
  `ConsentRecord`, `ConsentStatus`, `ConsentSource`, `Contract\ConsentStoreInterface` et `InMemoryConsentStore`.
- `SmsEventConsumer` : les rapports SMS des webhooks de `symfony/webhook` nommés dans `remote_event_consumers` —
  `SmsEvent::UNSUBSCRIBED` retire le consentement, une livraison, un échec ou un clic envoie `DeliveryReported`.
- Les événements `SmsSent`, `SmsReceived`, `RecipientOptedOut`, `RecipientOptedIn` et `DeliveryReported`, et les
  exceptions `InvalidSms`, `NumberRefused` et `RecipientOptedOut` sous `SmsExceptionInterface`.
- La configuration `from`, `require_mobile`, `max_segments`, `default_region`, `consent_store`, `replies` et
  `remote_event_consumers`.
- La cible de fuzz `sms-text`, sur le compteur de segments et le lecteur de mots-clés.
- La recette Flex dans `recipe/0.1` : le bundle inscrit et `config/packages/phil_sms.yaml`, son magasin de
  consentements et ses webhooks en commentaire.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
