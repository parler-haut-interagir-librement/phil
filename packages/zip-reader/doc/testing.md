# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The tests in `tests/Unit` run without a kernel, a database or a network. They build their archives themselves, honest
and false ones, in the temporary directory of the system.

The fuzz target `zip-reader`, in `tests/Fuzz`, reads any bytes as an archive and verifies that they give files within
the limits or an `ArchiveRefused`, and nothing else.

## Testing your application

Write the archives of your tests with `ZipArchive`, and open them with the `Limits` your application uses. Two cases are
worth a test of yours: an archive refused, whose reason reaches the person in their language, and a file refused on the
way, whose target is deleted:

```php
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;

$zip = new ZipArchive();
$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('../evil.php', '');
$zip->close();

try {
    $reader->open($path);
} catch (ArchiveRefused $refused) {
    assert(ArchiveProblem::UnsafePath === $refused->reason);
}
```
