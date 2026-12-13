<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Region;
use App\Support\Storefront\DeliveryAddressRules;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStorefront;
use Tests\TestCase;

/**
 * UAT-07: the checkout's delivery address has a governorate and a city / town. A new address needs both (an active city
 * of the active governorate); a saved address that is incomplete (from before UAT-07) cannot be ordered to, from the form
 * or a direct request, and is never changed for the customer.
 */
class CheckoutDeliveryAddressTest extends TestCase
{
    use InteractsWithStorefront, RefreshDatabase;

    private Customer $customer;

    private Governorate $hebron;

    private City $dura;

    private City $halhul;

    private City $closedCity;

    private City $nablusCity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->hebron = Governorate::query()->create(['name' => 'الخليل', 'slug' => 'hebron', 'status' => 'active']);
        $nablus = Governorate::query()->create(['name' => 'نابلس', 'slug' => 'nablus', 'status' => 'active']);
        $this->dura = City::query()->create(['governorate_id' => $this->hebron->id, 'name' => 'دورا', 'slug' => 'dura', 'status' => 'active']);
        $this->halhul = City::query()->create(['governorate_id' => $this->hebron->id, 'name' => 'حلحول', 'slug' => 'halhul', 'status' => 'active']);
        $this->closedCity = City::query()->create(['governorate_id' => $this->hebron->id, 'name' => 'مغلقة', 'slug' => 'closed', 'status' => 'inactive']);
        $this->nablusCity = City::query()->create(['governorate_id' => $nablus->id, 'name' => 'نابلس المدينة', 'slug' => 'nablus-city', 'status' => 'active']);

        $this->customer = Customer::factory()->create();
        $this->actingAs($this->customer, 'customer')
            ->postJson(route('customer.cart.items.store'), ['product_id' => $this->storefrontProduct()->id, 'quantity' => 1])->assertCreated();
    }

    public function test_the_new_address_form_has_a_required_governorate_then_a_city_of_it(): void
    {
        $html = $this->get(route('customer.checkout.show'))->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $governorates = $xpath->query('//div[@id="newAddressForm"]//select[@name="governorate_id"]/option');
        $this->assertSame(['', '— اختر المحافظة —'], [$governorates->item(0)->getAttribute('value'), trim($governorates->item(0)->textContent)]);
        $this->assertTrue($governorates->item(0)->hasAttribute('selected'), 'No governorate is chosen for the customer.');

        $city = $xpath->query('//div[@id="newAddressForm"]//select[@name="city_id"]')->item(0);
        $this->assertNotNull($city, 'The city / town select is on the form.');
        $this->assertStringContainsString('المدينة / البلدة', $html);
        $this->assertSame('— اختر المدينة / البلدة —', trim($xpath->query('option', $city)->item(0)->textContent));

        // Active cities only, each under its governorate for the script (data-governorate-id).
        $groups = [];
        foreach ($xpath->query('optgroup', $city) as $group) {
            $groups[$group->getAttribute('data-governorate-id')] = array_map(fn ($option) => trim($option->textContent), iterator_to_array($xpath->query('option', $group)));
        }
        $this->assertSame([(string) $this->hebron->id => ['حلحول', 'دورا'], (string) $this->nablusCity->governorate_id => ['نابلس المدينة']], $groups);
        $this->assertStringContainsString("import { addressLocations } from './storefront-address-location-fields.js';", file_get_contents(resource_path('js/storefront-checkout.js')));
    }

    public function test_a_new_address_with_a_matching_pair_is_saved_with_its_city_and_copied_into_the_cod_order(): void
    {
        $this->post(route('customer.checkout.store'), $this->newAddress(['governorate_id' => $this->hebron->id, 'city_id' => $this->dura->id]))
            ->assertRedirect(route('customer.dashboard'));

        $order = Order::query()->sole();
        $address = CustomerAddress::query()->sole();
        $this->assertSame([$this->hebron->id, $this->dura->id], [$address->governorate_id, $address->city_id]);
        $this->assertSame([$this->hebron->id, 'الخليل', $this->dura->id, 'دورا'],
            [$order->delivery_governorate_id, $order->delivery_governorate_name, $order->delivery_city_id, $order->delivery_city_name]);

        // The COD order is created as before.
        $this->assertSame(['cod', 'pending', 'pending', '25.00'], [$order->payment_method, $order->payment_status, $order->status, $order->grand_total]);
        $this->assertSame('ordered', Cart::query()->where('customer_id', $this->customer->id)->value('status'));
    }

    public function test_a_new_address_can_be_saved_from_checkout_and_the_region_is_shown_with_its_location(): void
    {
        $region = Region::query()->create(['name' => 'الجنوب', 'slug' => 'south', 'status' => 'active']);
        $this->hebron->update(['region_id' => $region->id]);

        $this->post(route('customer.addresses.store'), [
            'label' => 'المنزل',
            'recipient_name' => 'سلمى',
            'phone' => '0590000000',
            'region_id' => $region->id,
            'governorate_id' => $this->hebron->id,
            'city_id' => $this->dura->id,
            'address_line' => 'شارع الصف، بناية 4',
            'return_to' => 'checkout',
        ])->assertRedirect(route('customer.checkout.show'));

        $html = $this->get(route('customer.checkout.show'))->assertOk()->getContent();
        $this->assertStringContainsString('الجنوب، الخليل، دورا، شارع الصف، بناية 4', $html);
        $this->assertStringContainsString('formaction="'.route('customer.addresses.store').'"', $html);
        $this->assertStringContainsString('>حفظ العنوان<', $html);
    }

    public function test_a_new_address_without_a_governorate_or_a_city_or_with_an_invalid_city_is_refused(): void
    {
        foreach ([
            'no governorate' => [['governorate_id' => '', 'city_id' => (string) $this->dura->id], ['governorate_id' => 'اختر المحافظة.']],
            'no city' => [['governorate_id' => (string) $this->hebron->id, 'city_id' => ''], ['city_id' => 'اختر المدينة / البلدة.']],
            'no location' => [['governorate_id' => '', 'city_id' => ''], ['governorate_id' => 'اختر المحافظة.', 'city_id' => 'اختر المدينة / البلدة.']],
            'city of another governorate' => [['governorate_id' => (string) $this->hebron->id, 'city_id' => (string) $this->nablusCity->id], ['city_id' => 'المدينة / البلدة المختارة لا تتبع المحافظة المختارة.']],
            'inactive city' => [['governorate_id' => (string) $this->hebron->id, 'city_id' => (string) $this->closedCity->id], ['city_id' => 'المدينة / البلدة المختارة غير متاحة حالياً.']],
        ] as $label => [$location, $errors]) {
            $this->from(route('customer.checkout.show'))->post(route('customer.checkout.store'), $this->newAddress($location))
                ->assertRedirect(route('customer.checkout.show'))->assertSessionHasErrors($errors);

            // Back on the page: the messages beside their fields, and what was typed kept.
            $page = $this->get(route('customer.checkout.show'))->assertOk()->getContent();
            foreach ($errors as $field => $message) {
                $id = ['governorate_id' => 'checkout-governorate-error', 'city_id' => 'checkout-city-error'][$field];
                $this->assertStringContainsString("<p id=\"{$id}\" class=\"mt-1.5 text-xs font-semibold text-[#A13D2B]\">{$message}</p>", $page, $label);
            }
            $this->assertStringContainsString('شارع الصف، بناية 4', $page, "{$label}: the street is kept.");
            if ($location['governorate_id'] !== '') {
                $selected = $this->xpath($page)->query('//select[@name="governorate_id"]/option[@selected]')->item(0);
                $this->assertSame($location['governorate_id'], $selected->getAttribute('value'), "{$label}: the governorate is kept.");
            }
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, CustomerAddress::query()->count(), 'No address is saved from a refused checkout.');
        $this->assertSame('active', Cart::query()->where('customer_id', $this->customer->id)->value('status'));
    }

    public function test_the_recipient_phone_and_street_of_a_new_address_are_required(): void
    {
        $this->from(route('customer.checkout.show'))->post(route('customer.checkout.store'), $this->newAddress([
            'governorate_id' => $this->hebron->id, 'city_id' => $this->dura->id, 'recipient_name' => '', 'phone' => '', 'address_line' => '',
        ]))->assertSessionHasErrors(['recipient_name' => 'أدخل اسم المستلم.', 'phone' => 'أدخل رقم الهاتف.', 'address_line' => 'أدخل العنوان التفصيلي.']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_an_incomplete_saved_address_is_flagged_with_a_way_to_complete_it_and_return(): void
    {
        $incomplete = $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => null, 'address_line' => 'عنوان قديم']);
        $complete = $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => $this->dura->id, 'address_line' => 'عنوان كامل']);

        $xpath = $this->xpath($this->get(route('customer.checkout.show'))->assertOk()->getContent());
        $links = $xpath->query('//a[@data-complete-address]');
        $this->assertSame(1, $links->length, 'Only the incomplete address is flagged.');
        $this->assertSame(route('customer.addresses', ['edit' => $incomplete->id, 'return' => 'checkout']), $links->item(0)->getAttribute('href'));
        $this->assertSame(1, $xpath->query('//*[@data-incomplete-address]')->length);
        $this->assertNotNull($complete);
    }

    public function test_an_incomplete_saved_address_cannot_be_ordered_to_from_the_form(): void
    {
        foreach ([
            'no city' => ['governorate_id' => $this->hebron->id, 'city_id' => null],
            'no location' => ['governorate_id' => null, 'city_id' => null],
            'mismatched' => ['governorate_id' => $this->hebron->id, 'city_id' => $this->nablusCity->id],
            'city no longer active' => ['governorate_id' => $this->hebron->id, 'city_id' => $this->closedCity->id],
        ] as $label => $location) {
            $address = $this->savedAddress($location);

            $this->from(route('customer.checkout.show'))->post(route('customer.checkout.store'), ['addressChoice' => (string) $address->id, 'paymentMethod' => 'cod'])
                ->assertRedirect(route('customer.checkout.show'))->assertSessionHasErrors(['customer_address_id' => DeliveryAddressRules::INCOMPLETE_SAVED_ADDRESS]);

            $page = $this->get(route('customer.checkout.show'))->assertOk()->getContent();
            $this->assertStringContainsString('<p id="checkout-address-error" class="mt-3 text-sm font-semibold text-[#A13D2B]">'.DeliveryAddressRules::INCOMPLETE_SAVED_ADDRESS.'</p>', $page, $label);
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame('active', Cart::query()->where('customer_id', $this->customer->id)->value('status'));
    }

    public function test_a_direct_request_cannot_order_to_an_incomplete_saved_address(): void
    {
        $address = $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => null]);

        $this->postJson(route('customer.checkout.store'), ['payment_method' => 'cod', 'customer_address_id' => $address->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['customer_address_id' => DeliveryAddressRules::INCOMPLETE_SAVED_ADDRESS]);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_once_completed_the_saved_address_is_ordered_to_with_its_city(): void
    {
        $address = $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => null]);
        $this->post(route('customer.checkout.store'), ['addressChoice' => (string) $address->id, 'paymentMethod' => 'cod'])->assertSessionHasErrors('customer_address_id');

        // Completed from the address book (opened from the checkout), then ordered to.
        $this->patch(route('customer.addresses.update', $address), [
            'label' => $address->label, 'recipient_name' => $address->recipient_name, 'phone' => $address->phone, 'address_line' => $address->address_line,
            'governorate_id' => $this->hebron->id, 'city_id' => $this->halhul->id, 'return_to' => 'checkout',
        ])->assertRedirect(route('customer.checkout.show'));

        $this->post(route('customer.checkout.store'), ['addressChoice' => (string) $address->id, 'paymentMethod' => 'cod'])
            ->assertRedirect(route('customer.dashboard'));
        $order = Order::query()->sole();
        $this->assertSame([$address->id, $this->halhul->id, 'حلحول', 'cod'], [$order->customer_address_id, $order->delivery_city_id, $order->delivery_city_name, $order->payment_method]);
    }

    public function test_existing_saved_addresses_are_never_changed_by_the_checkout(): void
    {
        $legacy = [
            $this->savedAddress(['governorate_id' => null, 'city_id' => null]),
            $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => null]),
            $this->savedAddress(['governorate_id' => $this->hebron->id, 'city_id' => $this->nablusCity->id]),
        ];
        $before = CustomerAddress::query()->orderBy('id')->get()->map->only(['id', 'governorate_id', 'city_id', 'address_line', 'updated_at'])->all();
        $this->travel(5)->minutes();

        $this->get(route('customer.checkout.show'))->assertOk();
        foreach ($legacy as $address) {
            $this->post(route('customer.checkout.store'), ['addressChoice' => (string) $address->id, 'paymentMethod' => 'cod'])->assertSessionHasErrors('customer_address_id');
        }
        // A refused new address saves nothing either.
        $this->post(route('customer.checkout.store'), $this->newAddress(['governorate_id' => $this->hebron->id, 'city_id' => '']))->assertSessionHasErrors('city_id');

        $this->assertEquals($before, CustomerAddress::query()->orderBy('id')->get()->map->only(['id', 'governorate_id', 'city_id', 'address_line', 'updated_at'])->all());
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<string, mixed> the checkout form with a new address */
    private function newAddress(array $values): array
    {
        return array_merge(['addressChoice' => 'new', 'paymentMethod' => 'cod', 'recipient_name' => 'سلمى', 'phone' => '0590000000',
            'address_line' => 'شارع الصف، بناية 4'], $values);
    }

    private function savedAddress(array $location): CustomerAddress
    {
        return $this->storefrontAddress($this->customer, $location);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
