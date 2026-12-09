<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Liste de fournitures d'une classe (ex. « Collège Saint-Michel — 6e »).
 * Le parent la retrouve sur la boutique et ajoute tout au panier en une fois.
 */
class SchoolList extends Model
{
    protected $fillable = ['school', 'class_name', 'school_year', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function items(): HasMany
    {
        return $this->hasMany(SchoolListItem::class)->orderBy('position');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Écoles et classes publiées, pour les sélecteurs de la boutique. */
    public static function directory(): array
    {
        return static::active()
            ->orderBy('school')->orderBy('class_name')
            ->get(['id', 'school', 'class_name'])
            ->groupBy('school')
            ->map(fn ($lists, $school) => [
                'school' => $school,
                'classes' => $lists->map(fn ($l) => ['id' => $l->id, 'name' => $l->class_name])->values(),
            ])
            ->values()
            ->all();
    }
}
