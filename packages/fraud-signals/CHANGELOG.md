# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/fraud-signals` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-18

### Added

- `Submission::order()` and `Submission::signUp()`: the email and IP addresses, five countries by `CountrySource`, the
  shipping address, the payment fingerprint and the card attempts, each optional, checked and bounded;
  `InvalidSubmission` names the fact, never its value.
- The signals `CountryMismatch`, `CardAttempts`, `Velocity`, `ListedIp` and `ListedEmailDomain`, each named, weighted 1
  to 100, and explained by a `Finding`: a stable reason code, an English sentence and its parameters, never a fact of
  the submission.
- `FraudAssessor`: the weights of the findings add up to a score of 100 at most, and `Policy::of()` turns it into a
  `Decision` — `Accept`, `Review` or `Hold` —, with 30 and 70 by default; 64 signals at most, names checked and unique.
- The `observe` option: `Policy::of(observe: true)` runs and counts every signal but holds nothing, `observing` does so
  for some signals while the others decide; `Assessment::$wouldBe`, `$observedScore` and `isObserved()`, and a PSR-3
  warning naming the signals and the decisions, never a fact.
- `Digester`: the velocity facts normalized (email without `+tag`, address folded, IP by /24 or /64), then an
  HMAC-SHA256 under a key derived by `hash_hkdf()` from a secret of at least 32 bytes.
- `Contract\CounterStoreInterface` and `InMemoryCounterStore`, with fixed windows and a bound on its keys.
- `IpRangeList` (IPv4 and IPv6, CIDR, merged ranges and binary search, 4 MiB and 200 000 ranges at most) and
  `DomainList` (subdomains covered, 4 MiB and 200 000 domains at most), each bound of entries lowered by a second
  argument; `InvalidList` names the line at fault.
- `Contract\SignalInterface`, `Exception\FraudSignalsExceptionInterface` and `InvalidConfiguration`.
- The fuzz targets `ip-range-list`, `domain-list` and `submission`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
