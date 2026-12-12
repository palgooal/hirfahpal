<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Governorate extends Model
{
    protected $fillable = [
        'region_id',
        'city_id',
        'name',
        'slug',
        'status',
    ];

    public function cities()
    {
        return $this->hasMany(City::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    /** The city this governorate belongs to for product availability. */
    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
