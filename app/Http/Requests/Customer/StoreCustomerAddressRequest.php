<?php

namespace App\Http\Requests\Customer;

use App\Models\CustomerAddress;
use App\Models\Governorate;
use App\Support\Locations\LocationPair;
use App\Support\Storefront\DeliveryAddressRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCustomerAddressRequest extends FormRequest
{
    /** Another customer's address is refused (403) before any validation, so nothing about it is ever reported. */
    public function authorize(): bool
    {
        $customer = $this->user('customer');
        $address = $this->address();

        return $customer !== null && ($address === null || (int) $address->customer_id === (int) $customer->id);
    }

    /**
     * UAT-07: the recipient, phone, governorate, city and street are required. The governorate and the city are
     * required on the pair the address will hold (after()): an update may omit them to keep the stored values.
     */
    public function rules(): array
    {
        return [
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'label' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'address_line' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return DeliveryAddressRules::MESSAGES;
    }

    /**
     * The pair the address will hold (an omitted field keeps its stored value) must be complete and valid now: an active
     * governorate and an active city of it (Governorate → City). UAT-07: a stored pair is checked like a new one, so a
     * legacy address (no city, an inactive or mismatched pair) is completed on its next save; it is never changed
     * otherwise. LocationPair reports what is chosen first, then each missing value is reported as required.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $address = $this->address();
                $pair = [
                    LocationPair::GOVERNORATE => LocationPair::effective($this->all(), LocationPair::GOVERNORATE, $address?->governorate_id),
                    LocationPair::CITY => LocationPair::effective($this->all(), LocationPair::CITY, $address?->city_id),
                ];

                LocationPair::validate($validator, $pair, null, null, DeliveryAddressRules::LOCATION_MESSAGES);

                foreach ($pair as $field => $value) {
                    if (($value === null || $value === '') && ! $validator->errors()->has($field)) {
                        $validator->errors()->add($field, DeliveryAddressRules::MESSAGES["{$field}.required"]);
                    }
                }

                $regionId = $this->input('region_id');
                $governorateId = $pair[LocationPair::GOVERNORATE];
                if ($regionId !== null && $regionId !== '' && $governorateId !== null && $governorateId !== ''
                    && ! Governorate::query()->whereKey($governorateId)->where('region_id', $regionId)->exists()) {
                    $validator->errors()->add('governorate_id', 'المحافظة المختارة لا تتبع المنطقة المحددة.');
                }
            },
        ];
    }

    private function address(): ?CustomerAddress
    {
        $address = $this->route('address');

        return $address instanceof CustomerAddress ? $address : null;
    }
}
