# Testing

The code is written; its tests are not. Until they are, the package is not released.

An application tests its own rules and actions without a database, with `Store\InMemoryExpiryStore`, and with its own
implementations of `ContentInspector`, `ExpirySchedule` and `ExpiryAccess`.
