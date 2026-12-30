<?php

namespace App;

function read(\Tilttek\Exchange\Reservation\Reservation $object): string
{
    return (string) $object->spendingKey();
}

?>
