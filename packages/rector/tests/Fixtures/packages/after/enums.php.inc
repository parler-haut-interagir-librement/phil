<?php

namespace App;

function direction(\Phil\Enums\Sort\SortDirection $direction): \Phil\Enums\Sort\SortDirection
{
    return \Phil\Enums\Sort\SortDirection::Ascending === $direction ? \Phil\Enums\Sort\SortDirection::Descending : $direction;
}

?>
-----
<?php

namespace App;

function direction(\SortDirection $direction): \SortDirection
{
    return \SortDirection::Ascending === $direction ? \SortDirection::Descending : $direction;
}

?>
