<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\DeliveryAssignment;
use App\Models\DeliveryDriver;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithStorefront;
use Tests\TestCase;

/**
 * UAT-08: the customer's order has its own details page (customer.orders.show), no longer the orders list with one
 * order. The address is the checkout snapshot, the amounts are the stored ones, the delivery shows only what the
 * customer may see, and the receipt and review actions keep their conditions.
 */
class CustomerOrderDetailsPageTest extends TestCase
{
    use InteractsWithStorefront, RefreshDatabase;

    private Governorate $governorate;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();

        $this->governorate = Governorate::query()->forceCreate(['name' => 'الخليل', 'slug' => 'hebron', 'status' => 'active']);
        $this->city = City::query()->forceCreate(['governorate_id' => $this->governorate->id, 'name' => 'دورا', 'slug' => 'dura', 'status' => 'active']);
    }

    public function test_the_details_page_is_its_own_page_and_not_the_orders_list(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->placeOrder($customer);

        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))->assertOk()
            ->assertViewIs('pages.customer-dashboard')->assertSee('عرض تفاصيل الطلب')->assertSee(route('customer.orders.show', $order), false);

        $this->get(route('customer.orders.show', $order))->assertOk()
            ->assertViewIs('pages.customer-order')
            ->assertSee('data-order-details-page', false)
            ->assertSee($order->number)
            ->assertSee('تفاصيل الطلب')
            ->assertSee('العودة إلى الطلبات')
            ->assertSee('href="'.route('customer.orders.index').'" data-back-to-orders', false)
            ->assertDontSee('عرض تفاصيل الطلب')
            ->assertDontSee('آخر طلب')
            ->assertDontSee('data-dashboard-page', false);
    }

    public function test_the_address_is_the_checkout_snapshot_not_the_current_address_book(): void
    {
        $customer = Customer::factory()->create();
        $address = $this->savedAddress($customer);
        $order = $this->placeOrder($customer, $address);

        $address->update(['address_line' => 'عنوان معدّل لاحقاً', 'phone' => '0590000000']);
        $this->city->update(['name' => 'مدينة أعيدت تسميتها']);

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))->assertOk()
            ->assertSee('ليلى أحمد')->assertSee('0599123456')->assertSee('الخليل')->assertSee('دورا')
            ->assertSee('شارع الصف، بناية 4')->assertSee('الطابق الثاني')
            ->assertDontSee('عنوان معدّل لاحقاً')->assertDontSee('0590000000')->assertDontSee('مدينة أعيدت تسميتها')
            ->assertDontSee('طلب سابق لحفظ نسخة العنوان');
    }

    public function test_an_order_without_an_address_or_with_a_missing_legacy_address_says_so(): void
    {
        $customer = Customer::factory()->create();
        $this->fillCart($customer);
        $none = Order::query()->findOrFail($this->actingAs($customer, 'customer')
            ->postJson(route('customer.checkout.store'), ['payment_method' => 'cod'])->assertCreated()->json('id'));

        $this->get(route('customer.orders.show', $none))->assertOk()->assertSee('لم يُسجَّل عنوان توصيل لهذا الطلب.');

        $legacy = Order::query()->create(['number' => 'LEGACY-1', 'customer_id' => $customer->id, 'payment_method' => 'cod', 'grand_total' => 10]);
        $this->get(route('customer.orders.show', $legacy))->assertOk()->assertSee('عنوان التوصيل لهذا الطلب لم يعد متوفراً.');
    }

    public function test_the_amounts_and_payment_are_the_stored_ones_not_the_current_prices(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->placeOrder($customer, quantity: 2);
        Product::query()->update(['price' => 999]);

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))->assertOk()
            ->assertSee('2</bdi> × <bdi>25.00 ILS', false)
            ->assertSee('المجموع الفرعي')->assertSee('رسوم التوصيل')->assertSee('إجمالي المتجر')
            ->assertSee('data-grand-total><bdi>50.00 ILS', false)
            ->assertSee('الدفع عند الاستلام')
            ->assertSee('data-payment-status>بانتظار الدفع', false)
            ->assertDontSee('999.00')
            ->assertDontSee('الخصم')
            ->assertDontSee('المبلغ المسترد');
    }

    public function test_the_delivery_shows_the_progress_and_the_driver_name_only(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->placeOrder($customer, sku: 'SKU-INTERNAL-77');
        $vendorOrder = $order->vendorOrders()->firstOrFail();
        $driver = DeliveryDriver::factory()->create(['name' => 'سامر المندوب', 'phone' => '0571112223', 'email' => 'driver-secret@example.test']);
        DB::table('vendor_orders')->where('id', $vendorOrder->id)->update(['status' => 'out_for_delivery', 'delivery_driver_id' => $driver->id,
            'commission_amount' => 3.75, 'rejection_reason' => 'سبب داخلي سري']);
        DeliveryAssignment::query()->create(['vendor_order_id' => $vendorOrder->id, 'delivery_driver_id' => $driver->id,
            'status' => 'out_for_delivery', 'assigned_at' => now(), 'notes' => 'ملاحظة إسناد داخلية']);

        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))->assertOk()
            ->assertSee('data-delivery-info', false)->assertSee('خارج للتوصيل')->assertSee('سامر المندوب')
            ->assertDontSee('0571112223')->assertDontSee('driver-secret@example.test')->assertDontSee('ملاحظة إسناد داخلية')
            ->assertDontSee('SKU-INTERNAL-77')->assertDontSee('3.75')->assertDontSee('سبب داخلي سري');
    }

    public function test_the_receipt_and_review_actions_keep_their_conditions(): void
    {
        $customer = Customer::factory()->create();
        $order = $this->placeOrder($customer);
        $vendorOrder = $order->vendorOrders()->firstOrFail();
        $page = fn () => $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))->assertOk();
        $receipt = route('customer.orders.vendor-orders.confirm-receipt', [$order, $vendorOrder]);
        $reviews = route('customer.orders.reviews.store', $order);

        $page()->assertDontSee('تأكيد الاستلام')->assertDontSee($reviews, false);

        DB::table('vendor_orders')->where('id', $vendorOrder->id)->update(['status' => 'delivered', 'delivered_at' => now()]);
        $page()->assertSee($receipt, false)->assertSee('تأكيد الاستلام')->assertDontSee($reviews, false);

        $this->from(route('customer.orders.show', $order))->patch($receipt)->assertRedirect(route('customer.orders.show', $order));
        $this->assertSame('completed', $vendorOrder->fresh()->status);

        $page()->assertDontSee($receipt, false)->assertSee('تأكيد الاستلام:')
            ->assertSee($reviews, false)->assertSee('تقييم المتجر')->assertSee('إرسال تقييم المنتج');

        Review::query()->forceCreate(['order_id' => $order->id, 'vendor_order_id' => $vendorOrder->id, 'customer_id' => $customer->id,
            'vendor_id' => $vendorOrder->vendor_id, 'reviewable_type' => 'vendor', 'rating' => 4, 'status' => 'published']);
        $page()->assertSee('تم إرسال تقييمك: 4/5')->assertDontSee('تقييم المتجر <select', false)->assertSee('إرسال تقييم المنتج');
    }

    public function test_only_the_owner_can_open_the_details_page(): void
    {
        $owner = Customer::factory()->create();
        $order = $this->placeOrder($owner, $this->savedAddress($owner));

        auth('customer')->logout();
        $this->get(route('customer.orders.show', $order))->assertRedirect(route('customer.login'));

        $this->actingAs(Customer::factory()->create(), 'customer')->get(route('customer.orders.show', $order))
            ->assertForbidden()->assertDontSee($order->number)->assertDontSee('شارع الصف، بناية 4');
    }

    private function savedAddress(Customer $customer): CustomerAddress
    {
        return $customer->addresses()->create([
            'label' => 'Home', 'recipient_name' => 'ليلى أحمد', 'phone' => '0599123456',
            'governorate_id' => $this->governorate->id, 'city_id' => $this->city->id,
            'address_line' => 'شارع الصف، بناية 4', 'notes' => 'الطابق الثاني',
        ]);
    }

    private function fillCart(Customer $customer, int $quantity = 1, ?string $sku = null): Product
    {
        $product = $this->storefrontProduct('order-details-product', null, array_filter(['sku' => $sku]));
        $this->actingAs($customer, 'customer')->postJson(route('customer.cart.items.store'), ['product_id' => $product->id, 'quantity' => $quantity])->assertCreated();

        return $product;
    }

    private function placeOrder(Customer $customer, ?CustomerAddress $address = null, int $quantity = 1, ?string $sku = null): Order
    {
        $address ??= $this->savedAddress($customer);
        $this->fillCart($customer, $quantity, $sku);

        $id = $this->actingAs($customer, 'customer')
            ->postJson(route('customer.checkout.store'), ['customer_address_id' => $address->id, 'payment_method' => 'cod'])
            ->assertCreated()->json('id');

        return Order::query()->findOrFail($id);
    }
}
