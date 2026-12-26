<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Company extends Model
{
    protected $fillable = [
        'ragione_sociale',
        'forma_giuridica',
        'p_iva',
        'ateco',
        'intestatario',
        'anno_fondazione',
        'indirizzo',
        'lat',
        'lng',
        'telefono_centralino',
        'email_generica',
        'orari',
        'stima_addetti',
        'riassunto',
        'is_nonprofit',
        'sito_web',
        'settore',
        'nicchia_merceologica',
        'pec',
        'codice_sdi',
        'messaging_channels',
        'social_profiles',
        'note_campo',
        'descrizione_ai',
        'is_locked',
    ];

    protected $casts = [
        'orari' => 'array',
        'messaging_channels' => 'array',
        'social_profiles' => 'array',
        'is_nonprofit' => 'boolean',
        'is_locked' => 'boolean',
        'lat' => 'decimal:7',
        'lng' => 'decimal:7',
    ];

    public function snapshots(): HasMany
    {
        return $this->hasMany(CompanySnapshot::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(CompanyScore::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CompanyDocument::class);
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'company_contact')
            ->withPivot(['role', 'is_decision_maker', 'is_primary', 'status'])
            ->withTimestamps();
    }

    public function sources(): MorphMany
    {
        return $this->morphMany(IntelligenceSource::class, 'sourceable');
    }
}
