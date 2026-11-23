<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'shift_type',
        'start_time',
        'end_time',
        'break_duration',
        'total_duration',
        'grace_time_late',
        'overtime_after',
        'description',
        'status',
        'alternate_off_enabled',
        'alternate_off_day',
        'alternate_off_pattern',
    ];

    protected $casts = [
        'breaks_enabled' => 'boolean',
        'breaks' => 'array',
        'working_days' => 'array',
        'alternate_off_enabled' => 'boolean',
    ];

    public function isAlternateOffOn(CarbonInterface $date): bool
    {
        if (! $this->alternate_off_enabled || ! $this->alternate_off_day || ! $this->alternate_off_pattern) {
            return false;
        }

        if (strcasecmp($date->format('l'), $this->alternate_off_day) !== 0) {
            return false;
        }

        $weekOfMonth = (int) ceil($date->day / 7);
        $offWeeks = $this->alternate_off_pattern === '1st_3rd' ? [1, 3] : [2, 4];

        return in_array($weekOfMonth, $offWeeks, true);
    }

    public function assignedShifts(): HasMany
    {
        return $this->hasMany(AssignedShift::class, 'shift_id');
    }

    public function rotationShifts(): HasMany
    {
        return $this->hasMany(ShiftRotationShift::class, 'shift_id');
    }
}
