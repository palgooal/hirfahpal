<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAddress extends Model
{
    protected $fillable = [
        'customer_id',
        'governorate_id',
        'city_id',
        'label',
        'recipient_name',
        'phone',
        'address_line',
        'notes',
        'latitude',
        'longitude',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_default' => 'boolean',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function governorate()
    {
        return $this->belongsTo(Governorate::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    /**
     * UAT-07: whether an order can be delivered to this address as it is now: a recipient, a phone and a street, an
     * active governorate and an active city of that governorate. Saved addresses from before UAT-07 may miss the city or
     * hold a pair that is no longer valid; they are never changed for the customer, only refused at checkout.
     */
    public function isCompleteForDelivery(): bool
    {
        foreach (['recipient_name', 'phone', 'address_line'] as $field) {
            if (trim((string) $this->{$field}) === '') {
                return false;
            }
        }

        $governorate = $this->governorate;
        $city = $this->city;

        return $governorate !== null && $city !== null
            && $governorate->status === 'active' && $city->status === 'active'
            && (int) $city->governorate_id === (int) $governorate->id;
    }
}
