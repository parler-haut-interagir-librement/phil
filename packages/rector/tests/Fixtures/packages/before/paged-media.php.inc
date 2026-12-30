<?php

namespace App;

function read(\Phil\PagedMedia\Gotenberg\Exception\GotenbergFailure $object): string
{
    return (string) $object->trace;
}

?>
