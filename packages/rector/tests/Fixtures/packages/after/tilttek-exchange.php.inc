<?php

namespace App;

function read(\Tilttek\Exchange\Reservation\Reservation $object): string
{
    return (string) $object->spendingKey();
}

?>
-----
<?php

namespace App;

function read(\Tilttek\Exchange\Reservation\Reservation $object): string
{
    return (string) $object->holdKey();
}

?>
