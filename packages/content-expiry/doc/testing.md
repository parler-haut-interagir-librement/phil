# Testing

The package is tested on SQLite, MySQL, MariaDB and PostgreSQL, with the real scheduler, trash and audit trail in a
Symfony application, and its templates in a browser, 320 pixels wide and by the keyboard alone.

An application tests its own rules and actions without a database, with `Store\InMemoryExpiryStore`, and with its own
implementations of `ContentInspector`, `ExpirySchedule` and `ExpiryAccess`.
