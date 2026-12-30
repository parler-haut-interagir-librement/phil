<?php

namespace App\Ordering;

use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\DddBundle\Domain\Identifier\Identifier;

final readonly class OrderId extends Identifier
{
    /**
     * @throws InvalidValue
     */
    public static function read(string $value): self
    {
        return self::fromString($value);
    }
}

?>
-----
<?php

namespace App\Ordering;

use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\DddBundle\Domain\Identifier\Identifier;

final readonly class OrderId extends \Phil\Ddd\Identifier\Identifier
{
    /**
     * @throws \Phil\Ddd\Exception\InvalidValue
     */
    public static function read(string $value): self
    {
        return self::fromString($value);
    }
}

?>
