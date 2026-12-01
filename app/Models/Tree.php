<?php

namespace App\Models;

use App\Enums\TreeStatus;
use Database\Factories\TreeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Tree extends Model
{
    /** @use HasFactory<TreeFactory> */
    use HasFactory;

    protected $fillable = [
        'seed_id',
        'idempotency_key',
    ];

    protected $attributes = [
        'level' => 0,
        'progress' => 0,
        'health' => 100,
        'status' => 'ACTIVE',
    ];

    protected function casts(): array
    {
        return [
            'status' => TreeStatus::class,
            'last_care_at' => 'datetime',
            'next_care_at' => 'datetime',
            'last_decay_at' => 'datetime',
            'harvested_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function seed(): BelongsTo
    {
        return $this->belongsTo(Seed::class);
    }

    public function effects(): HasMany
    {
        return $this->hasMany(Effect::class);
    }

    public function harvest(): int
    {
        return DB::transaction(function () {
            $tree = self::query()
                ->whereKey($this->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $tree->status === TreeStatus::Mature,
                409,
                'Este árbol no está listo para cosechar.'
            );

            $reward = $tree->seed->harvest_reward;

            $tree->forceFill([
                'status' => TreeStatus::Harvested,
                'harvested_at' => now(),
                'next_care_at' => null,
            ])->save();

            $tree->effects()
                ->where('status', true)
                ->update(['status' => false]);

            $tree->user()->increment('coins', $reward);

            return $reward;
        }, 3);
    }
}
