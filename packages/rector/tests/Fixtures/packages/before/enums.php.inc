<?php

namespace App;

function direction(\Phil\Enums\Sort\SortDirection $direction): \Phil\Enums\Sort\SortDirection
{
    return \Phil\Enums\Sort\SortDirection::Ascending === $direction ? \Phil\Enums\Sort\SortDirection::Descending : $direction;
}

?>
