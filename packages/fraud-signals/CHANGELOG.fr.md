<!-- phil-dev source-sha256=b9b8f12ace62aaa3f8182d9eba687bed76e3257310978a6ed86dbe0afe04e36f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/fraud-signals` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `Submission::order()` et `Submission::signUp()` : les adresses courriel et IP, cinq pays par `CountrySource`,
  l'adresse de livraison, l'empreinte du paiement et les essais de carte, chacun facultatif, vérifié et borné ;
  `InvalidSubmission` nomme le fait, jamais sa valeur.
- Les signaux `CountryMismatch`, `CardAttempts`, `Velocity`, `ListedIp` et `ListedEmailDomain`, chacun nommé, pesé de 1
  à 100 et expliqué par un `Finding` : un code de raison stable, une phrase anglaise et ses paramètres, jamais un fait de
  la soumission.
- `FraudAssessor` : les poids des constats s'additionnent en un score de 100 au plus, et `Policy::of()` le change en
  `Decision` — `Accept`, `Review` ou `Hold` —, à 30 et 70 par défaut ; 64 signaux au plus, noms vérifiés et uniques.
- L'option `observe` : `Policy::of(observe: true)` fait tourner et compter chaque signal sans rien retenir, `observing`
  le fait pour certains signaux pendant que les autres décident ; `Assessment::$wouldBe`, `$observedScore` et
  `isObserved()`, et un avertissement PSR-3 qui nomme les signaux et les décisions, jamais un fait.
- `Digester` : les faits de vélocité normalisés (courriel sans `+étiquette`, adresse repliée, IP par /24 ou /64), puis
  un HMAC-SHA256 sous une clé dérivée par `hash_hkdf()` d'un secret d'au moins 32 octets.
- `Contract\CounterStoreInterface` et `InMemoryCounterStore`, à fenêtres fixes et au nombre de clés borné.
- `IpRangeList` (IPv4 et IPv6, CIDR, plages fusionnées et dichotomie, 4 Mio et 200 000 plages au plus) et `DomainList`
  (sous-domaines couverts, 4 Mio et 200 000 domaines au plus), chaque borne des entrées abaissée par un second
  argument ; `InvalidList` nomme la ligne fautive.
- `Contract\SignalInterface`, `Exception\FraudSignalsExceptionInterface` et `InvalidConfiguration`.
- Les cibles de fuzz `ip-range-list`, `domain-list` et `submission`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
