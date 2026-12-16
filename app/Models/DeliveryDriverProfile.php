<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryDriverProfile extends Model
{
    protected $fillable = [
        'delivery_driver_id',
        'region_id',
        'governorate_id',
        'city_id',
        'vehicle_type',
        'vehicle_plate',
        'delivery_fee',
        'is_available',
        'approval_status',
        'approved_at',
        'approved_by',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'delivery_fee' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function deliveryDriver()
    {
        return $this->belongsTo(DeliveryDriver::class);
    }

    public function governorate()
    {
        return $this->belongsTo(Governorate::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
