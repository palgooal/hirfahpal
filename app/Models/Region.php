<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'status',
    ];

    public function governorates()
    {
        return $this->hasMany(Governorate::class);
    }
}
