<?php

namespace App\Models;

use Database\Factories\SeedFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Seed extends Model
{
    /** @use HasFactory<SeedFactory> */
    use HasFactory;

    protected $fillable = [
        'seed_name',
        'is_special',
        'cares_per_level',
        'harvest_reward',
    ];

    protected function casts(): array
    {
        return [
            'is_special' => 'boolean',
        ];
    }

    public function trees(): HasMany
    {
        return $this->hasMany(Tree::class);
    }
}
