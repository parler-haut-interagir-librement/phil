# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the members' activity | Implement `Application\Contract\ActivitySourceInterface` and name the service under `evaluation.activity_source` |
| Lock members another way | Alias `Application\Contract\MemberLocksInterface` to your own service |
| Keep the levels elsewhere | Alias `Phil\TrustLevels\Contract\TrustStoreInterface` to your own service |
| Keep the pseudonyms elsewhere | Alias `Phil\TrustLevels\Contract\PseudonymStoreInterface` to your own service |
| Decide who hides a content another way | Alias `Phil\ModerationBundle\Application\Contract\TrustedHiders` to your own service; the bundle keeps it |
| React to a change of level | Listen to `Phil\TrustLevels\Event\TrustLevelChanged`; set `notifications.enabled: false` to replace the bundle's notices |
| Word the notices | Translate `trust_levels.raised` and `trust_levels.lowered` in the `phil_notifications` domain, and resolve the subject `trust_level` |
| Answer the privacy requests another way | Set `privacy.enabled: false` and tag your own `PersonalDataExporter` and `PersonalDataEraser` |
| Journal the pseudonyms | Listen to `Phil\TrustLevels\Event\PseudonymAssumed` and `PseudonymUnmasked` |
| Evaluate from your own code | Dispatch `Application\Message\EvaluateMember` or `EvaluateAllMembers`, or call `Application\Evaluations` |
