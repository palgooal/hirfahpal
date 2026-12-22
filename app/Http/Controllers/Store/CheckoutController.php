<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Cart;
use App\Models\CustomerAddress;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\VendorOrder;
use App\Notifications\OrderDeliveryScheduled;
use App\Notifications\VendorOrderPlaced;
use App\Support\Locations\LocationPair;
use App\Support\Orders\DeliveryAddress;
use App\Support\Storefront\CartAvailability;
use App\Support\Storefront\CustomerOrderJson;
use App\Support\Storefront\DeliveryAddressRules;
use App\Support\Storefront\DeliveryScheduling;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            $choice = $request->input('addressChoice');
            $request->merge([
                'payment_method' => $request->input('paymentMethod'),
                'customer_address_id' => is_string($choice) && ctype_digit($choice) ? (int) $choice : null,
            ]);
        }
        // UAT-07: a new address needs the recipient, phone, governorate, city and street, with an active city of the
        // active governorate (LocationPair), as in the address book.
        $newAddress = $request->input('addressChoice') === 'new';
        $addressField = $newAddress ? 'required' : 'nullable';
        $data = Validator::make($request->all(), [
            'customer_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'payment_method' => ['required', 'in:online,cod'],
            'delivery_fees' => ['array'],
            'delivery_fees.*' => ['numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // Browser checkout must explicitly book a slot. JSON clients from before scheduling existed keep working;
            // they are assigned the first legal date and morning slot below.
            'requested_delivery_date' => [$request->expectsJson() ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'delivery_time_slot' => [$request->expectsJson() ? 'nullable' : 'required', 'in:morning,afternoon,evening'],
            'recipient_name' => [$addressField, 'string', 'max:255'],
            'phone' => [$addressField, 'string', 'max:32'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'address_line' => [$addressField, 'string', 'max:500'],
        ], DeliveryAddressRules::MESSAGES)->after(function ($validator) use ($newAddress, $request): void {
            if (! $newAddress) {
                return;
            }
            // What is chosen first (LocationPair), then each missing value as required, as in the address book.
            $pair = [LocationPair::GOVERNORATE => $request->input(LocationPair::GOVERNORATE), LocationPair::CITY => $request->input(LocationPair::CITY)];
            LocationPair::validate($validator, $pair, null, null, DeliveryAddressRules::LOCATION_MESSAGES);
            foreach ($pair as $field => $value) {
                if (($value === null || $value === '') && ! $validator->errors()->has($field)) {
                    $validator->errors()->add($field, DeliveryAddressRules::MESSAGES["{$field}.required"]);
                }
            }

            $regionId = $request->integer('region_id');
            $governorateId = $request->integer(LocationPair::GOVERNORATE);
            if ($regionId > 0 && $governorateId > 0 && ! $validator->errors()->has(LocationPair::GOVERNORATE)) {
                $governorate = Governorate::query()->find($governorateId, ['id', 'region_id']);
                if ($governorate === null || (int) $governorate->region_id !== $regionId) {
                    $validator->errors()->add('region_id', 'The selected region does not belong to the selected governorate.');
                }
            }
        })->after(function ($validator) use ($request): void {
            if ($validator->errors()->has('requested_delivery_date') || ! filled($request->input('requested_delivery_date'))) {
                return;
            }

            try {
                $selected = CarbonImmutable::createFromFormat('Y-m-d', (string) $request->input('requested_delivery_date'))->startOfDay();
            } catch (\Throwable) {
                return;
            }
            $cart = $this->checkoutCart($request, $request->user('customer')->id);
            $minimum = DeliveryScheduling::minimumDate($cart->items->pluck('product'));
            if ($selected->lt($minimum)) {
                $validator->errors()->add('requested_delivery_date', 'The selected delivery date is earlier than the preparation and delivery time.');
            }
        })->validate();

        if (! $request->expectsJson() && ! $newAddress) {
            $request->validate(['customer_address_id' => ['required']]);
        }

        $customer = $request->user('customer');
        if (! empty($data['customer_address_id'])) {
            $savedAddress = $customer->addresses()->with(['governorate', 'city'])->find($data['customer_address_id']);
            abort_unless($savedAddress, 403, 'The selected address does not belong to this customer.');
            // UAT-07: an incomplete saved address is refused here (and again under lock below), for the form and JSON alike.
            if (! $savedAddress->isCompleteForDelivery()) {
                throw ValidationException::withMessages(['customer_address_id' => DeliveryAddressRules::INCOMPLETE_SAVED_ADDRESS]);
            }
        }

        $cart = $this->checkoutCart($request, $customer->id);

        // CART-FIX-01: a browser form goes back to the cart with an Arabic message when the cart is empty or a line
        // cannot be ordered; JSON keeps its responses. The checks below (and again under lock) stay authoritative.
        if (! $request->expectsJson() && $cart->items->isEmpty()) {
            return redirect()->route('cart')->withErrors(['cart' => 'السلة فارغة.']);
        }
        if (! $request->expectsJson() && CartAvailability::issues($cart->items) !== []) {
            return redirect()->route('cart')->withErrors(['cart' => CartAvailability::CHECKOUT_BLOCKED]);
        }
        abort_if($cart->items->isEmpty(), 422, 'Cart is empty.');

        foreach ($cart->items as $item) {
            abort_unless($item->product->isSellable(), 422, "Product [{$item->product->name}] is no longer available for sale.");
            abort_if($item->product->availableStockQuantity() < $item->quantity, 422, "Product [{$item->product->name}] is out of stock.");
        }

        $order = DB::transaction(function () use ($cart, $customer, $data, $request) {
            $lockedCart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedCart->status === 'active', 422, 'This cart has already been submitted.');
            // ORD-BE-001: the delivery address is copied from the address row as it is now, in this transaction.
            // A saved address is read again locked FOR UPDATE with its owner (a concurrent edit or delete is
            // ordered before or after the copy; a deleted or foreign address ends in 403). Lock order: cart,
            // address, then products ascending (VEN-BE-019).
            $deliveryAddress = null;

            if ($request->input('addressChoice') === 'new') {
                $deliveryAddress = $customer->addresses()->create([
                    'label' => 'عنوان الطلب', 'recipient_name' => $data['recipient_name'], 'phone' => $data['phone'],
                    'governorate_id' => $data['governorate_id'], 'city_id' => $data['city_id'], 'address_line' => $data['address_line'],
                ]);
                $data['customer_address_id'] = $deliveryAddress->id;
            } elseif (! empty($data['customer_address_id'])) {
                $deliveryAddress = CustomerAddress::query()
                    ->whereKey($data['customer_address_id'])
                    ->where('customer_id', $customer->id)
                    ->lockForUpdate()
                    ->first();

                abort_unless($deliveryAddress, 403, 'The selected address does not belong to this customer.');

                // UAT-07: checked again on the locked row (an edit may have landed after the first check); the whole
                // transaction is rolled back and the customer sees the same message.
                if (! $deliveryAddress->load(['governorate', 'city'])->isCompleteForDelivery()) {
                    throw ValidationException::withMessages(['customer_address_id' => DeliveryAddressRules::INCOMPLETE_SAVED_ADDRESS]);
                }
            }

            $deliveryColumns = $deliveryAddress
                ? DeliveryAddress::snapshotColumns($deliveryAddress->load(['governorate', 'city']))
                : DeliveryAddress::noAddressColumns();
            // Lock every product up front in ascending id order, so concurrent checkouts
            // (and vendor accepts) always take product locks in the same order (VEN-BE-019).
            $lockedProducts = Product::query()
                ->whereIn('id', $cart->items->pluck('product_id')->unique()->sort()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->load(['vendor.profile'])
                ->keyBy('id');

            $minimumDeliveryDate = DeliveryScheduling::minimumDate($lockedProducts->values());
            $requestedDeliveryDate = isset($data['requested_delivery_date'])
                ? CarbonImmutable::createFromFormat('Y-m-d', $data['requested_delivery_date'])->startOfDay()
                : $minimumDeliveryDate;
            if ($requestedDeliveryDate->lt($minimumDeliveryDate)) {
                throw ValidationException::withMessages(['requested_delivery_date' => 'The selected delivery date is earlier than the preparation and delivery time.']);
            }

            $groupedItems = $cart->items->groupBy(fn ($item) => $item->product->vendor_id);
            $subtotal = $cart->items->sum(fn ($item) => $item->quantity * $lockedProducts->get($item->product_id)?->sellingPrice());
            // Never trust browser-provided delivery fees. Each vendor sub-order is a delivery task, so it receives
            // the fee configured for the selected delivery address's active region.
            $regionalDeliveryFee = $this->regionDeliveryFee($deliveryAddress?->governorate_id);
            $deliveryFees = $groupedItems->keys()->mapWithKeys(
                fn ($vendorId) => [$vendorId => $regionalDeliveryFee]
            )->all();
            $deliveryTotal = collect($deliveryFees)->sum();

            $order = Order::query()->create([
                'number' => $this->nextOrderNumber(),
                'customer_id' => $customer->id,
                'customer_address_id' => $data['customer_address_id'] ?? null,
                'status' => 'pending',
                'payment_method' => $data['payment_method'],
                'payment_status' => 'pending',
                'subtotal' => $subtotal,
                'delivery_total' => $deliveryTotal,
                'grand_total' => $subtotal + $deliveryTotal,
                'notes' => $data['notes'] ?? null,
                'requested_delivery_date' => $requestedDeliveryDate->toDateString(),
                'delivery_time_slot' => $data['delivery_time_slot'] ?? 'morning',
                ...$deliveryColumns,
            ]);

            foreach ($groupedItems as $vendorId => $items) {
                $vendorSubtotal = $items->sum(fn ($item) => $item->quantity * $lockedProducts->get($item->product_id)?->sellingPrice());
                $deliveryFee = (float) ($deliveryFees[$vendorId] ?? 0);

                $vendorOrder = VendorOrder::query()->create([
                    'number' => $order->number.'-V'.$vendorId,
                    'order_id' => $order->id,
                    'vendor_id' => $vendorId,
                    'status' => 'pending',
                    'subtotal' => $vendorSubtotal,
                    'delivery_fee' => $deliveryFee,
                    'total' => $vendorSubtotal + $deliveryFee,
                    'vendor_response_due_at' => now()->addDay(),
                ]);

                foreach ($items as $item) {
                    $product = $lockedProducts->get($item->product_id);
                    abort_if($product === null, 422, 'A product in the cart is no longer available.');
                    abort_unless($product->isSellable(), 422, "Product [{$product->name}] is no longer available for sale.");
                    abort_if($product->availableStockQuantity() < $item->quantity, 422, "Product [{$product->name}] is out of stock.");
                    $unitPrice = $product->sellingPrice();

                    $orderItem = $order->items()->create([
                        'vendor_order_id' => $vendorOrder->id,
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'quantity' => $item->quantity,
                        'unit_price' => $unitPrice,
                        'line_total' => $item->quantity * $unitPrice,
                    ]);

                    $order->stockReservations()->create([
                        'product_id' => $product->id,
                        'vendor_order_id' => $vendorOrder->id,
                        'order_item_id' => $orderItem->id,
                        'quantity' => $item->quantity,
                        'status' => 'reserved',
                        'reserved_at' => now(),
                    ]);
                }
            }

            Payment::query()->create([
                'order_id' => $order->id,
                'method' => $data['payment_method'],
                'status' => 'pending',
                'amount' => $order->grand_total,
            ]);

            $cart->update(['status' => 'ordered']);

            return $order;
        });

        $order->load(['vendorOrders.vendor', 'vendorOrders.items']);
        $order->vendorOrders->each(function (VendorOrder $vendorOrder): void {
            $vendorOrder->vendor?->notify(new VendorOrderPlaced($vendorOrder));
        });
        Admin::query()->where('status', 'active')->each(fn (Admin $admin) => $admin->notify(new OrderDeliveryScheduled($order)));

        return $request->expectsJson()
            ? response()->json(CustomerOrderJson::order($order->load(['vendorOrders.items', 'payment'])), 201)
            : redirect()->route('customer.dashboard')->with('success', 'تم إنشاء الطلب '.$order->number.' بنجاح.');
    }

    private function nextOrderNumber(): string
    {
        return 'HF-'.now()->format('Ymd-His').'-'.random_int(100, 999);
    }

    private function regionDeliveryFee(?int $governorateId): float
    {
        if (! $governorateId) {
            return 0.0;
        }

        $governorate = Governorate::query()
            ->whereKey($governorateId)
            ->where('status', 'active')
            ->with(['region' => fn ($query) => $query->where('status', 'active')])
            ->first(['id', 'region_id']);

        return max(0, (float) ($governorate?->region?->delivery_fee ?? 0));
    }

    private function checkoutCart(Request $request, int $customerId): Cart
    {
        $customerCart = Cart::query()
            ->with('items.product.vendor')
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->first();

        $guestCart = Cart::query()
            ->with('items.product.vendor')
            ->where('session_id', $request->session()->getId())
            ->whereNull('customer_id')
            ->where('status', 'active')
            ->first();

        if ($guestCart && $customerCart) {
            foreach ($guestCart->items as $guestItem) {
                $customerItem = $customerCart->items->firstWhere('product_id', $guestItem->product_id);

                if ($customerItem) {
                    $customerItem->update([
                        'quantity' => $customerItem->quantity + $guestItem->quantity,
                        'unit_price' => $guestItem->unit_price,
                    ]);

                    continue;
                }

                $customerCart->items()->create([
                    'product_id' => $guestItem->product_id,
                    'quantity' => $guestItem->quantity,
                    'unit_price' => $guestItem->unit_price,
                ]);
            }

            $guestCart->update(['status' => 'abandoned']);

            return $customerCart->fresh('items.product.vendor');
        }

        if ($guestCart) {
            $guestCart->update(['customer_id' => $customerId]);

            return $guestCart->fresh('items.product.vendor');
        }

        return $customerCart ?? abort(404, 'Cart not found.');
    }
}
