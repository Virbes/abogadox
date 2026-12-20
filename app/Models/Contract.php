<?php

namespace App\Models;

use App\Enums\ContractStatus;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $client_id
 * @property int $contract_template_id
 * @property array<string, mixed> $data
 * @property ContractStatus $status
 * @property string|null $generated_file_path
 * @property Carbon|null $created_at
 * @property-read Client $client
 * @property-read ContractTemplate $template
 */
#[Fillable(['client_id', 'contract_template_id', 'data', 'status', 'generated_file_path'])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'status' => ContractStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ContractTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ContractTemplate::class, 'contract_template_id');
    }

    /**
     * @return HasMany<FormRequest, $this>
     */
    public function formRequests(): HasMany
    {
        return $this->hasMany(FormRequest::class);
    }

    public function latestFormRequest(): ?FormRequest
    {
        return $this->formRequests()->latest('id')->first();
    }
}
