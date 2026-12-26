# Testing

The package has no test yet: its unit, integration and browser tests are still to be written.

## In your application

Name a `ContentPublisher` of the tests that notes the items it is given, and freeze the service `clock` with the
`MockClock` of `symfony/clock`: `Publications::publishDue()` then publishes what is due at that moment, without the
command.
