<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyScore extends Model
{
    use HasFactory;

    protected $table = 'company_scores';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'gap_score' => 'integer',
            'scale_signals' => 'array',
            'evaluated_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
