<?php

namespace App\Models;

use App\Support\GenderField;
use Database\Factories\ContractTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property string $name
 * @property string $file_path
 * @property string|null $original_file_path
 * @property list<array{name: string, label: string, type: string, sample_text: string|null, male_text?: string|null, female_text?: string|null}> $fields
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
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public function normalizeSubmittedData(array $data): array
    {
        $normalized = [];
        $errors = [];

        foreach ($this->fields ?? [] as $field) {
            $name = $field['name'];
            $value = trim((string) ($data[$name] ?? ''));

            if (! GenderField::isGender($field)) {
                $normalized[$name] = $value;

                continue;
            }

            $resolved = GenderField::resolve($field, $value);

            if ($resolved === null) {
                $errors['data.'.$name] = GenderField::invalidMessage($field);

                continue;
            }

            $normalized[$name] = $resolved;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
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
