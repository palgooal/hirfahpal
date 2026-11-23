{{-- A vendor order's customer actions, shared by the orders list and the order details: confirm receipt once delivered,
     then rate the store and each product once completed (each rating once). $order, $vendorOrder. --}}
@if ($vendorOrder->status === 'delivered')
  <form method="POST" action="{{ route('customer.orders.vendor-orders.confirm-receipt', [$order, $vendorOrder]) }}" class="shrink-0">@csrf @method('PATCH')
    <button type="submit" class="rounded-[12px] border border-olive bg-surface px-3 py-2 text-xs font-bold text-olive">تأكيد الاستلام</button>
  </form>
@elseif ($vendorOrder->status === 'completed')
  @php($vendorReview = $order->reviews->first(fn ($review) => $review->vendor_order_id === $vendorOrder->id && $review->reviewable_type === 'vendor'))
  @if ($vendorReview)
    <span class="text-xs font-bold text-olive">تم إرسال تقييمك: {{ $vendorReview->rating }}/5</span>
  @else
    <form method="POST" action="{{ route('customer.orders.reviews.store', $order) }}" class="flex items-center gap-2">@csrf
      <input type="hidden" name="vendor_order_id" value="{{ $vendorOrder->id }}">
      <label class="text-xs font-semibold text-muted">تقييم المتجر <select name="vendor_rating" required class="rounded-lg border border-line bg-canvas px-2 py-1 text-ink"><option value="">—</option>@foreach (range(1, 5) as $rating)<option value="{{ $rating }}">{{ $rating }}</option>@endforeach</select></label>
      <button type="submit" class="rounded-[12px] border border-olive bg-surface px-3 py-2 text-xs font-bold text-olive">إرسال التقييم</button>
    </form>
  @endif
  @foreach ($vendorOrder->items as $orderItem)
    @php($productReview = $order->reviews->first(fn ($review) => $review->vendor_order_id === $vendorOrder->id && $review->product_id === $orderItem->product_id && $review->reviewable_type === 'product'))
    @if ($productReview)
      <span class="text-xs font-bold text-olive">تم تقييم المنتج {{ $orderItem->product_name }}: {{ $productReview->rating }}/5</span>
    @else
      <form method="POST" action="{{ route('customer.orders.reviews.store', $order) }}" class="flex items-center gap-2">@csrf
        <input type="hidden" name="vendor_order_id" value="{{ $vendorOrder->id }}">
        <input type="hidden" name="product_id" value="{{ $orderItem->product_id }}">
        <label class="text-xs font-semibold text-muted">تقييم المنتج {{ $orderItem->product_name }} <select name="product_rating" required class="rounded-lg border border-line bg-canvas px-2 py-1 text-ink"><option value="">—</option>@foreach (range(1, 5) as $rating)<option value="{{ $rating }}">{{ $rating }}</option>@endforeach</select></label>
        <button type="submit" class="rounded-[12px] border border-olive bg-surface px-3 py-2 text-xs font-bold text-olive">إرسال تقييم المنتج</button>
      </form>
    @endif
  @endforeach
@endif
