<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class IntelligenceSource extends Model
{
    protected $guarded = [];

    protected $casts = [
        'captured_at' => 'datetime',
        'is_verified' => 'boolean',
    ];

    public function sourceable(): MorphTo
    {
        return $this->morphTo();
    }
}
