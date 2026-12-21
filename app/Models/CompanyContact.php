<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class CompanyContact extends Pivot
{
    protected $table = 'company_contact';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_decision_maker' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }
}
