<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Monitor extends Model
{
    protected $fillable = [
        'user_id',
        'url',
        'check_interval',
        'threshold',
        'status',
        'last_checked_at',
        'consecutive_failures',
    ];

    protected $casts = [
        'last_checked_at' => 'datetime',
        'check_interval' => 'integer',
        'threshold' => 'integer',
        'consecutive_failures' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(MonitorCheck::class);
    }

    public function uptimePercentage(): ?float
    {
        $total = $this->checks()->count();

        if ($total === 0) {
            return null;
        }

        $up = $this->checks()->where('is_up', true)->count();

        return round(($up / $total) * 100, 2);
    }

    public function scopeDue(Builder $query): Builder
    {
        $intervalExpr = match (DB::getDriverName()) {
            'mysql', 'mariadb' => 'DATE_ADD(last_checked_at, INTERVAL check_interval MINUTE) <= NOW()',
            'pgsql'            => "last_checked_at + (check_interval * interval '1 minute') <= NOW()",
            default            => "datetime(last_checked_at, '+' || check_interval || ' minutes') <= datetime('now')",
        };

        return $query->where(function (Builder $q) use ($intervalExpr) {
            $q->whereNull('last_checked_at')->orWhereRaw($intervalExpr);
        });
    }
}
