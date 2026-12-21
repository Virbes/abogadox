<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

class ContractRowsImport implements ToArray
{
    /**
     * @param  array<int, array<int, mixed>>  $array
     */
    public function array(array $array): void
    {
        // Rows are read with Excel::toArray().
    }
}
