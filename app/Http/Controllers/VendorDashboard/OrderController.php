<?php

namespace App\Http\Controllers\VendorDashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\VendorDashboard\RejectVendorOrderRequest;
use App\Models\DeliveryAssignment;
use App\Models\DeliveryDriver;
use App\Models\DeliveryDriverProfile;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\VendorOrder;
use App\Notifications\DeliveryTaskAssigned;
use App\Support\Inventory\StockCommitmentException;
use App\Support\Inventory\StockReservationLifecycle;
use App\Support\Orders\DeliveryNotifications;
use App\Support\Orders\DriverCash;
use App\Support\Orders\OrderStatusLifecycle;
use App\Support\Orders\VendorOrderJson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    /**
     * ORD-02A: the lifecycle timestamps the details page shows, each only when its column exists in the schema
     * (customer_receipt_confirmed_at is missing from some databases, see VEN-BE-020). There is no preparing timestamp.
     */
    private const DETAIL_TIMESTAMPS = ['accepted_at', 'rejected_at', 'ready_at', 'delivered_at', 'customer_receipt_confirmed_at', 'completed_at'];

    /** ORD-02A: allowedActions() keys and the action endpoints they open (orders/{vendorOrder}/{action}). */
    private const DETAIL_ACTIONS = ['accept' => 'accept', 'reject' => 'reject', 'mark_preparing' => 'preparing', 'mark_ready' => 'ready'];

    public function index(Request $request): JsonResponse
    {
        $vendor = $request->user('vendor');

        $orders = VendorOrder::query()
            ->with(['order.customer', 'items.product.primaryImage', 'deliveryAssignment.deliveryDriver'])
            ->where('vendor_id', $vendor->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->input('search');

                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('number', 'like', '%'.$search.'%')
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('number', 'like', '%'.$search.'%'))
                        ->orWhereHas('order.customer', fn ($customerQuery) => $customerQuery->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->boolean('needs_response'), fn ($query) => $query->where('status', 'pending'))
            // VEN-BE-032 (ORD-01A): newest first, the id breaking ties, so orders created in the same second keep one
            // order and every page holds its own slice (none twice, none missing), as in the vendor products list.
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 12))
            ->withQueryString();

        // VEN-BE-023 (ORD-BE-001's vendor part): no delivery address is published to the vendor, so none is exposed.
        return response()->json([
            // E2-MVP batch 05 (VEN-BE-023, the vendor orders list): each row through the explicit allowlist; the
            // paginator's own fields (current_page, last_page, total, links...) are unchanged.
            'orders' => $orders->through(fn (VendorOrder $vendorOrder) => VendorOrderJson::vendorOrder($vendorOrder)),
            'statuses' => $this->statuses(),
        ]);
    }

    public function show(Request $request, VendorOrder $vendorOrder): JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        $vendorOrder->load([
            'order.customer',
            'items.product.images',
            'deliveryAssignment.deliveryDriver',
            'deliveryDriver',
            'stockReservations.product',
        ]);

        // VEN-BE-023 (ORD-BE-001's vendor part): no delivery address is published to the vendor, so none is exposed.
        return response()->json([
            // E2-MVP batch 05 (VEN-BE-023): an explicit allowlist instead of the serialized models.
            'order' => VendorOrderJson::vendorOrder($vendorOrder),
            'allowed_actions' => $this->allowedActions($vendorOrder),
        ]);
    }

    /**
     * ORD-02A: the vendor order details page (VEN-BE-023, this page only): the owner's order, another vendor's or an
     * unknown one is 404. The page and its JSON refresh (a JSON request to the same URL) carry the same minimal data,
     * built field by field in details(); no model or relation is serialized, and the other order endpoints are unchanged.
     */
    public function page(Request $request, VendorOrder $vendorOrder): View|JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);
        $details = $this->details($vendorOrder);

        return $request->expectsJson()
            ? response()->json(['order' => $details])
            : view('vendor-dashboard.order-details', [
                'details' => $details,
                'deliveryDrivers' => $this->assignableDrivers()->with('profile.region')->orderBy('name')->get(),
                'deliveryRegion' => $vendorOrder->order?->deliveryAddress()->regionName(),
                'deliveryHistory' => OrderStatusHistory::query()->where('vendor_order_id', $vendorOrder->id)->oldest('id')->get(),
            ]);
    }

    /**
     * Vendor Accept is the stock commitment point (VEN-BE-019): the order
     * state change and the stock commitment succeed or roll back together.
     */
    public function accept(Request $request, VendorOrder $vendorOrder, StockReservationLifecycle $stock, OrderStatusLifecycle $orders): JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        try {
            DB::transaction(function () use ($vendorOrder, $stock, $orders): void {
                // Re-read under lock so a repeated or concurrent Accept sees the new state.
                $lockedOrder = VendorOrder::query()->whereKey($vendorOrder->id)->lockForUpdate()->firstOrFail();
                abort_unless($lockedOrder->status === 'pending', 422, 'Only pending orders can be accepted.');

                $stock->commitForVendorOrder($lockedOrder);

                $lockedOrder->update([
                    'status' => 'accepted',
                    'accepted_at' => now(),
                    'rejected_at' => null,
                    'rejection_reason' => null,
                ]);

                $orders->syncParentForVendorOrder($lockedOrder);
            });
        } catch (StockCommitmentException $exception) {
            abort(422, $exception->getMessage());
        }

        return $this->orderResponse($vendorOrder, 'Order accepted successfully.');
    }

    public function reject(RejectVendorOrderRequest $request, VendorOrder $vendorOrder, StockReservationLifecycle $stock, OrderStatusLifecycle $orders): JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        DB::transaction(function () use ($request, $vendorOrder, $stock, $orders): void {
            $lockedOrder = VendorOrder::query()->whereKey($vendorOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedOrder->status === 'pending', 422, 'Only pending orders can be rejected.');

            $lockedOrder->update([
                'status' => 'rejected',
                'rejected_at' => now(),
                'rejection_reason' => $request->validated('rejection_reason'),
            ]);

            // Release only: physical stock was never decremented for these reservations.
            $stock->releaseForVendorOrder($lockedOrder);
            $orders->syncParentForVendorOrder($lockedOrder);
        });

        return $this->orderResponse($vendorOrder, 'Order rejected successfully.');
    }

    public function markPreparing(Request $request, VendorOrder $vendorOrder, OrderStatusLifecycle $orders): JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        DB::transaction(function () use ($vendorOrder, $orders): void {
            $lockedOrder = VendorOrder::query()->whereKey($vendorOrder->id)->lockForUpdate()->firstOrFail();
            // VEN-BE-020 (slice 1): SRS §4.5, Accepted → Preparing only; a repeat is refused like a repeated Accept.
            abort_unless($lockedOrder->status === 'accepted', 422, 'Only accepted orders can move to preparing.');

            $lockedOrder->update([
                'status' => 'preparing',
                'accepted_at' => $lockedOrder->accepted_at ?? now(),
            ]);

            $orders->syncParentForVendorOrder($lockedOrder);
        });

        return $this->orderResponse($vendorOrder, 'Order marked as preparing.');
    }

    public function markReady(Request $request, VendorOrder $vendorOrder, OrderStatusLifecycle $orders): JsonResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        DB::transaction(function () use ($vendorOrder, $orders): void {
            $lockedOrder = VendorOrder::query()->whereKey($vendorOrder->id)->lockForUpdate()->firstOrFail();
            // VEN-BE-020 (slice 1): SRS §4.5, Preparing → Ready for Delivery only; Preparing is never skipped or repeated.
            abort_unless($lockedOrder->status === 'preparing', 422, 'Only preparing orders can be marked ready.');

            $lockedOrder->update([
                'status' => 'ready_for_delivery',
                'accepted_at' => $lockedOrder->accepted_at ?? now(),
                'ready_at' => $lockedOrder->ready_at ?? now(),
            ]);

            $orders->syncParentForVendorOrder($lockedOrder);
        });

        return $this->orderResponse($vendorOrder, 'Order marked as ready for delivery.');
    }

    /** The vendor assigns an eligible delivery partner once their own order is ready. */
    public function assignDriver(Request $request, VendorOrder $vendorOrder, OrderStatusLifecycle $orders): JsonResponse|RedirectResponse
    {
        $this->authorizeOrder($request, $vendorOrder);

        $data = $request->validate([
            'delivery_driver_id' => ['bail', 'required', 'integer', Rule::exists('delivery_drivers', 'id')->where('status', 'active')],
        ]);

        $assignment = DB::transaction(function () use ($request, $vendorOrder, $data, $orders): DeliveryAssignment {
            $lockedOrder = VendorOrder::query()->whereKey($vendorOrder->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedOrder->status === 'ready_for_delivery', 422, 'Only ready orders can be assigned to a driver.');

            $driver = DeliveryDriver::query()->whereKey($data['delivery_driver_id'])->lockForUpdate()->first();
            $profile = DeliveryDriverProfile::query()
                ->where('delivery_driver_id', $data['delivery_driver_id'])
                ->lockForUpdate()
                ->first();
            if ($driver?->status !== 'active' || $profile?->approval_status !== 'approved' || ! $profile->is_available) {
                throw ValidationException::withMessages(['delivery_driver_id' => 'The selected delivery driver is not available.']);
            }

            $parent = Order::query()->whereKey($lockedOrder->order_id)->lockForUpdate()->first();
            if (! DriverCash::isCashOnDelivery($parent) && ! DriverCash::isPrepaid($parent)) {
                throw ValidationException::withMessages(['delivery_driver_id' => 'لا يمكن تعيين مندوب قبل تأكيد دفع الطلب الإلكتروني.']);
            }

            $assignment = DeliveryAssignment::query()->create([
                'vendor_order_id' => $lockedOrder->id,
                'delivery_driver_id' => $driver->id,
                'assigned_by_vendor' => true,
                'status' => 'assigned',
                'assigned_at' => now(),
                'cod_amount' => DriverCash::isCashOnDelivery($parent) ? $lockedOrder->total : null,
            ]);
            $lockedOrder->update(['delivery_driver_id' => $driver->id, 'status' => 'assigned']);
            $orders->syncParentForVendorOrder($lockedOrder);
            OrderStatusHistory::query()->create([
                'order_id' => $lockedOrder->order_id,
                'vendor_order_id' => $lockedOrder->id,
                'status' => 'delivery_assigned',
                'actor_type' => 'vendor',
                'actor_id' => $request->user('vendor')->id,
                'note' => 'Delivery driver assigned by vendor.',
            ]);

            $assignment->load(['vendorOrder.order', 'vendorOrder.vendor', 'deliveryDriver']);
            $assignment->deliveryDriver->notify(new DeliveryTaskAssigned($assignment));
            DeliveryNotifications::send($assignment, 'assigned');

            return $assignment;
        });

        if (! $request->expectsJson()) {
            return back()->with('success', 'تم إرسال مهمة التوصيل إلى المندوب.');
        }

        return $this->orderResponse($vendorOrder, 'Delivery driver assigned successfully.');
    }

    private function authorizeOrder(Request $request, VendorOrder $vendorOrder): void
    {
        abort_unless((int) $vendorOrder->vendor_id === (int) $request->user('vendor')->id, 404);
    }

    /**
     * ORD-02A: the details page's data, an explicit whitelist: the vendor order's own number, status, dates, rejection
     * reason and amounts as stored, its items' snapshot fields, and the actions allowedActions() permits. Never the
     * customer, the address, the driver, the parent order, the commission, the response deadline or stock reservations.
     *
     * @return array<string, mixed>
     */
    private function details(VendorOrder $vendorOrder): array
    {
        $columns = Schema::getColumnListing($vendorOrder->getTable());
        $timeline = [];
        foreach (self::DETAIL_TIMESTAMPS as $column) {
            if (in_array($column, $columns, true)) {
                $timeline[$column] = $vendorOrder->getAttribute($column)?->toJSON();
            }
        }

        $items = $vendorOrder->items()
            ->orderBy('id')
            ->get(['id', 'product_name', 'product_sku', 'quantity', 'unit_price', 'line_total'])
            ->map(fn ($item) => [
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'quantity' => (int) $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ])
            ->all();

        return [
            'id' => $vendorOrder->id,
            'number' => $vendorOrder->number,
            'status' => $vendorOrder->status,
            'created_at' => $vendorOrder->created_at?->toJSON(),
            'timeline' => $timeline,
            'rejection_reason' => $vendorOrder->rejection_reason,
            'subtotal' => $vendorOrder->subtotal,
            'delivery_fee' => $vendorOrder->delivery_fee,
            'total' => $vendorOrder->total,
            'items' => $items,
            'actions' => array_values(array_map(
                fn (string $key) => self::DETAIL_ACTIONS[$key],
                array_keys(array_filter($this->allowedActions($vendorOrder)))
            )),
        ];
    }

    private function orderResponse(VendorOrder $vendorOrder, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            // E2-MVP batch 05 (VEN-BE-023, the four vendor actions): the same relations, through the explicit allowlist.
            'order' => VendorOrderJson::vendorOrder($vendorOrder->fresh(['order.customer', 'items.product.primaryImage'])),
            'allowed_actions' => $this->allowedActions($vendorOrder->fresh()),
        ]);
    }

    private function allowedActions(VendorOrder $vendorOrder): array
    {
        return [
            'accept' => $vendorOrder->status === 'pending',
            'reject' => $vendorOrder->status === 'pending',
            'mark_preparing' => $vendorOrder->status === 'accepted',
            'mark_ready' => $vendorOrder->status === 'preparing',
        ];
    }

    private function statuses(): array
    {
        return [
            'pending' => 'Pending',
            'accepted' => 'Accepted',
            'preparing' => 'Preparing',
            'ready_for_delivery' => 'Ready for delivery',
            'assigned' => 'Assigned',
            'out_for_delivery' => 'Out for delivery',
            'delivered' => 'Delivered',
            'completed' => 'Completed',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
        ];
    }

    private function assignableDrivers()
    {
        return DeliveryDriver::query()
            ->where('status', 'active')
            ->whereHas('profile', fn ($query) => $query->where('approval_status', 'approved')->where('is_available', true));
    }
}
