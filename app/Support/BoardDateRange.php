<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class BoardDateRange
{
    public static function apply(Builder $query, Request $request): Builder
    {
        if ($request->input('period') !== 'custom') {
            return $query;
        }

        $dates = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'start_date.required' => 'Tanggal Awal wajib diisi.',
            'end_date.required' => 'Tanggal Akhir wajib diisi.',
            'start_date.date_format' => 'Tanggal Awal tidak valid.',
            'end_date.date_format' => 'Tanggal Akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal Akhir tidak boleh sebelum Tanggal Awal.',
        ]);

        return $query->where('tasks.created_at', '>=', Carbon::parse($dates['start_date'])->startOfDay())
            ->where('tasks.created_at', '<', Carbon::parse($dates['end_date'])->addDay()->startOfDay());
    }
}
