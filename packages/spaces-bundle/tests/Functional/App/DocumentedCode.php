<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Functional\App;

use LogicException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The classes the documentation gives to copy, loaded from its text: what is run is what people read.
 */
final class DocumentedCode
{
    public const string GROUP_SPACES = 'App\Spaces\GroupSpaces';

    private function __construct()
    {
    }

    public static function load(): void
    {
        if (class_exists(self::GROUP_SPACES, false)) {
            return;
        }

        $documentation = (string) file_get_contents(\dirname(__DIR__, 3).'/doc/installation.md');

        if (1 !== preg_match('/```php\n(namespace App\\\\Spaces;.*?)```/s', $documentation, $code)) {
            throw new LogicException('The documentation no longer shows GroupSpaces.');
        }

        $file = TestKernel::root().'/GroupSpaces.php';
        new Filesystem()->dumpFile($file, "<?php\n\ndeclare(strict_types=1);\n\n".$code[1]);

        require $file;
    }
}
