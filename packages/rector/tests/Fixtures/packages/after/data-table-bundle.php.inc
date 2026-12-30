<?php

namespace App;

function direction(\Phil\DataTableBundle\Application\Query\SortDirection $direction): \Phil\DataTableBundle\Application\Query\SortDirection
{
    return \Phil\DataTableBundle\Application\Query\SortDirection::Asc === $direction ? \Phil\DataTableBundle\Application\Query\SortDirection::Desc : $direction;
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
