<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    protected $table = 'city';

    protected $fillable = [
        'state_id', 'lgd_code', 'name', 'type_code', 'type', 'district_code', 'district_name',
    ];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
