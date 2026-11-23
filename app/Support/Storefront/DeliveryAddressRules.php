<?php

namespace App\Support\Storefront;

/**
 * UAT-07: the Arabic messages of a customer delivery address, shared by the address book (StoreCustomerAddressRequest)
 * and the checkout's new address (CheckoutController), so both refuse an incomplete address with the same words. The
 * recipient, phone, governorate, city and street are required; the governorate and the city must be active and the city
 * must belong to the governorate (LocationPair, with LOCATION_MESSAGES as its overrides).
 */
final class DeliveryAddressRules
{
    /** @var array<string, string> field.rule => message */
    public const MESSAGES = [
        'label.required' => 'أدخل اسم العنوان.',
        'recipient_name.required' => 'أدخل اسم المستلم.',
        'phone.required' => 'أدخل رقم الهاتف.',
        'governorate_id.required' => 'اختر المحافظة.',
        'governorate_id.integer' => 'المحافظة المختارة غير صحيحة.',
        'governorate_id.exists' => 'المحافظة المختارة غير صحيحة.',
        'city_id.required' => 'اختر المدينة / البلدة.',
        'city_id.integer' => 'المدينة / البلدة المختارة غير صحيحة.',
        'city_id.exists' => 'المدينة / البلدة المختارة غير صحيحة.',
        'address_line.required' => 'أدخل العنوان التفصيلي.',
    ];

    /** @var array<string, string> LocationPair message key => message */
    public const LOCATION_MESSAGES = [
        'governorate_missing' => 'اختر المحافظة.',
        'governorate_invalid' => 'المحافظة المختارة غير صحيحة.',
        'governorate_inactive' => 'المحافظة المختارة غير متاحة حالياً.',
        'city_invalid' => 'المدينة / البلدة المختارة غير صحيحة.',
        'city_inactive' => 'المدينة / البلدة المختارة غير متاحة حالياً.',
        'mismatch' => 'المدينة / البلدة المختارة لا تتبع المحافظة المختارة.',
    ];

    /** A saved address chosen at checkout that CustomerAddress::isCompleteForDelivery() refuses. */
    public const INCOMPLETE_SAVED_ADDRESS = 'عنوان التوصيل المختار غير مكتمل. حدّث المحافظة والمدينة / البلدة وبيانات العنوان، ثم أكمل الطلب.';
}
