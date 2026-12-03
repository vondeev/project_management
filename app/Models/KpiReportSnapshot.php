<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class KpiReportSnapshot extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function generatedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => CarbonImmutable::parse($value, 'UTC')->toISOString(),
        );
    }

    protected function cutoff(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => CarbonImmutable::parse($value, 'UTC')->toISOString(),
        );
    }

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'filters' => 'array',
            'payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('KPI snapshots are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('KPI snapshots are immutable.');
        });
    }
}
