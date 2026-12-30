# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the links | Implement `Contract\ShareLinkStore` over the application's database, with a unique index on `tokenHash`; never delete a row, the owner sees what was shared |
| Keep a revocation whatever happens at the same moment | Implement `Contract\MarksShareLinks` on the store of the links: one `UPDATE` for the alert, where the row is neither alerted nor revoked, and one for the revocation, where it is not revoked. Any store several processes share needs it |
| Renew the hash of a password | Implement `Contract\RenewsPasswordHash` on the store of the links: one `UPDATE` of the hash, where the row still has the current one |
| Count the visits | Implement `Contract\VisitStore`: a counter per link, and the distinct day and fingerprint pairs |
| Keep the daily salts | Implement `Contract\DailySalts` in a cache or a table, and delete the salts of past days |
| Share a subtree | Implement `Contract\Hierarchy` over the application's tree of documents, pages or collections |
| Turn sharing off for a container | Implement `Contract\SharingPolicy` and pass it to `ShareLinks` |
| Tell the owner of an alert | Implement `Contract\ThresholdListener`, for instance with phil/notifications-bundle |
