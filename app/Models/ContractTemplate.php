<?php

namespace App\Models;

use Database\Factories\ContractTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $file_path
 * @property string|null $original_file_path
 * @property list<array{name: string, label: string, type: string, sample_text: string|null}> $fields
 */
#[Fillable(['name', 'file_path', 'original_file_path', 'fields'])]
class ContractTemplate extends Model
{
    /** @use HasFactory<ContractTemplateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
        ];
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * @return list<string>
     */
    public function fieldNames(): array
    {
        return array_map(
            fn (array $field): string => $field['name'],
            $this->fields ?? [],
        );
    }

    /**
     * Column titles for the Excel sample: the form label when it exists.
     *
     * @return list<string>
     */
    public function spreadsheetHeadings(): array
    {
        $headings = ['cliente'];
        $used = ['cliente' => true];

        foreach ($this->fields ?? [] as $field) {
            $label = trim($field['label']);
            $heading = $label !== '' ? $label : $field['name'];
            $key = mb_strtolower($heading);

            if (isset($used[$key])) {
                $heading .= ' ('.$field['name'].')';
                $key = mb_strtolower($heading);
            }

            $used[$key] = true;
            $headings[] = $heading;
        }

        return $headings;
    }
}
