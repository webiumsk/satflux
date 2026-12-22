<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, int>|null $period_floors Counter floor per numbering period (see DocumentSequenceService::syncPeriod).
 * @property string|null $client_series_ref Id of the local-first series this sequence counts for; null for the default sequence.
 * @property string|null $client_series_purpose Purpose of that series ("bitcoin"), null for an ordinary one.
 */
class CompanyDocumentSequence extends Model
{
    protected $fillable = [
        'company_id',
        'document_type',
        'name',
        'format',
        'reset_period',
        'is_default',
        'client_series_ref',
        'client_series_purpose',
        'period_key',
        'last_number',
        'period_floors',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'last_number' => 'integer',
            'period_floors' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
