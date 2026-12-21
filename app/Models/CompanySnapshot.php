<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySnapshot extends Model
{
    use HasFactory;

    protected $table = 'company_snapshots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'has_valid_ssl' => 'boolean',
            'is_mobile_friendly' => 'boolean',
            'http_status' => 'integer',
            'load_time_ms' => 'integer',
            'canali_esterni' => 'array',
            'delta_metrics' => 'array',
            'social_channels' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
