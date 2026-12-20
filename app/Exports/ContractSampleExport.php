<?php

namespace App\Exports;

use App\Models\ContractTemplate;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ContractSampleExport implements FromArray, WithHeadings
{
    public function __construct(private ContractTemplate $template) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['cliente', ...$this->template->fieldNames()];
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        $example = ['Nombre del cliente'];

        foreach ($this->template->fields as $field) {
            $example[] = $field['sample_text'] ?: $field['label'];
        }

        return [$example];
    }
}
