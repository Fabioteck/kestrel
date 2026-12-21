<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Contact extends Model
{
    use HasFactory;

    protected $table = 'contacts';

    protected $guarded = ['id'];

    protected $casts = [
        'social_profiles' => 'array',
        'messaging_channels' => 'array',
    ];

    public const ROLES = [
        'titolare' => 'Titolare / Proprietario',
        'referente_trattativa' => 'Referente Commerciale / Trattativa',
        'collaboratore' => 'Collaboratore Stretto / Tuttofare',
        'segreteria' => 'Segreteria / Amministrazione',
        'referente_tecnico' => 'Referente Tecnico',
    ];

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_contact')
            ->using(CompanyContact::class)
            ->withPivot(['role', 'is_decision_maker', 'is_primary', 'status'])
            ->withTimestamps();
    }

    public function sources(): MorphMany
    {
        return $this->morphMany(IntelligenceSource::class, 'sourceable');
    }
}
