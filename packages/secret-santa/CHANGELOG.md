# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/secret-santa` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-28

### Added

- `Drawer`: a draw of 2 to 1,000 participants as a single loop, a single loop when one is found, or any complete
  draw; uniform shuffles checked against the rules first, then a matching that finds a draw whenever one exists and
  joins its loops within a budget; participants sorted first, the system's secure source by default.
- `Constraints`: forbidden pairs one way or both, groups kept apart in one rule, earlier gifts not repeated, at most
  100,000 rules.
- `Draw` and `Pair`: one gift per participant, never to oneself, with receivers, givers, pairs, loops and mutual pairs.
- `DrawSeed`: a 32-byte seed, its SHA-256 commitment checked in constant time, and the engine of a draw that anyone
  draws again.
- `Repairer` and `Repair`: a withdrawal or a late arrival mended by changing one to three gifts, with the givers to
  tell.
- `JsonCodec`: draws and rules as versioned JSON, every field checked, within a size limit.
- The exceptions `SecretSantaException`, `InvalidInput`, `NoValidDraw` and `InvalidEncoding`.
- The fuzz target of the codec, and the benchmark of draws, of a repair and of decoding.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
