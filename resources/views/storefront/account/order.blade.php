{{--
  UAT-08: the customer's own order (customer.orders.show). Every value is read from the order as it was stored: the
  delivery address from its checkout snapshot (Order::deliveryAddress()), the prices and totals from the order, its
  vendor orders and its items, never recomputed from the current products. The delivery shows only what the customer
  JSON publishes (the driver's name and the delivery's progress); never the driver's contact, SKUs, commission,
  internal reasons or payment gateway data.
--}}
@php
  $paymentMethods = ['cod' => 'الدفع عند الاستلام', 'online' => 'دفع إلكتروني'];
  $paymentStatuses = ['pending' => 'بانتظار الدفع', 'paid' => 'مدفوع', 'failed' => 'تعذّر الدفع', 'refunded' => 'مسترد', 'partially_refunded' => 'مسترد جزئياً'];
  $deliveryStatuses = ['assigned' => 'تم تعيين مندوب', 'accepted' => 'قبل المندوب التوصيل', 'picked_up' => 'استلم المندوب الطلب',
      'out_for_delivery' => 'خارج للتوصيل', 'delivered' => 'تم التسليم', 'failed' => 'تعذّر التسليم'];
  $address = $order->deliveryAddress();
  $money = fn ($amount) => number_format((float) $amount, 2).' '.$currency;
@endphp
<main data-order-details-page>
  @include('storefront.account.page-header', [
      'current' => 'تفاصيل الطلب',
      'eyebrow' => 'الطلبات',
      'title' => 'تفاصيل الطلب',
      'subtitle' => 'المنتجات وحالة كل متجر وعنوان التوصيل والدفع كما سُجّلت عند إتمام الطلب.',
  ])
  <section class="bg-canvas px-4 py-10 sm:py-12 lg:px-8">
    <div class="mx-auto grid max-w-[1216px] gap-6 lg:grid-cols-[250px_minmax(0,1fr)] lg:items-start">
      @include('storefront.account.sidebar', ['active' => 'orders'])
      <div class="min-w-0">
        <a href="{{ route('customer.orders.index') }}" data-back-to-orders class="mb-4 inline-flex items-center gap-2 text-sm font-bold text-olive hover:underline">
          <i data-lucide="chevron-right" class="h-4 w-4"></i><span>العودة إلى الطلبات</span>
        </a>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1.45fr)_minmax(260px,.75fr)] xl:items-start">
          <div class="flex min-w-0 flex-col gap-6">
            <section class="rounded-[20px] border border-line bg-surface px-5 py-5 shadow-card sm:px-6" aria-labelledby="orderNumberTitle">
              <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-start">
                  <p class="text-xs font-bold text-copper">رقم الطلب</p>
                  <h2 id="orderNumberTitle" class="mt-1 text-[22px] font-semibold leading-8 text-ink"><bdi>{{ $order->number }}</bdi></h2>
                  <p class="mt-1 text-xs leading-5 text-muted"><bdi>{{ $order->created_at?->format('Y/m/d H:i') ?? '—' }}</bdi> — <bdi>{{ $order->vendorOrders->count() }}</bdi> تجار، <bdi>{{ $order->items->sum('quantity') }}</bdi> منتجات</p>
                </div>
                <span data-order-status class="w-fit rounded-full border border-copper/30 bg-copper/10 px-3 py-1.5 text-xs font-bold text-copper">{{ config('marketplace.order_statuses.'.$order->status, $order->status) }}</span>
              </div>
              @if (filled($order->notes))
                <p class="mt-4 rounded-[14px] border border-line bg-canvas/60 p-3 text-sm leading-6 text-muted"><span class="font-semibold text-ink">ملاحظاتك:</span> {{ $order->notes }}</p>
              @endif
            </section>

            @forelse ($order->vendorOrders as $vendorOrder)
              @php($assignment = $vendorOrder->deliveryAssignment)
              @php($deliveryStatus = $assignment ? ($deliveryStatuses[$assignment->status] ?? null) : null)
              <section class="overflow-hidden rounded-[20px] border border-line bg-surface shadow-card" data-vendor-order="{{ $vendorOrder->id }}">
                <header class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                  <span class="flex min-w-0 items-center gap-3 text-start">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border-2 border-copper/20 bg-copper/10 text-sm font-bold text-copper">{{ $vendorOrder->vendor?->profile?->store_initials }}</span>
                    <span class="min-w-0">
                      <strong class="block truncate text-sm font-bold text-ink">{{ $vendorOrder->vendor?->profile?->store_name ?? 'متجر غير متاح' }}</strong>
                      <span class="block text-xs text-muted"><bdi>{{ $vendorOrder->number }}</bdi></span>
                    </span>
                  </span>
                  <span data-vendor-order-status class="w-fit rounded-full border border-olive/20 bg-olive/10 px-3 py-1 text-xs font-bold text-olive">{{ config('marketplace.vendor_statuses.'.$vendorOrder->status, $vendorOrder->status) }}</span>
                </header>

                @php($progress = \App\Support\Orders\VendorOrderProgress::stages($vendorOrder->status))
                <div class="border-b border-line px-5 py-4 sm:px-6" data-order-progress>
                  <h3 class="mb-3 text-sm font-bold text-ink">مسار الطلب</h3>
                  <ol class="grid gap-2 sm:grid-cols-3">
                    @foreach ($progress as $label => $stage)
                      <li class="rounded-xl border px-3 py-2 text-sm {{ $stage === 'done' ? 'border-olive/30 bg-olive/10 text-olive' : ($stage === 'current' ? 'border-copper/40 bg-copper/10 text-copper' : 'border-line bg-canvas text-muted') }}" data-progress-stage="{{ $stage }}">
                        <strong class="block">{{ $label }}</strong><span class="text-xs">{{ ['done' => 'مكتملة', 'current' => 'المرحلة الحالية', 'upcoming' => 'قادمة'][$stage] }}</span>
                      </li>
                    @endforeach
                  </ol>
                  @if (\App\Support\Orders\VendorOrderProgress::isStopped($vendorOrder->status))
                    <p class="mt-2 text-xs font-semibold text-[#A13D2B]">توقف مسار الطلب: {{ config('marketplace.vendor_statuses.'.$vendorOrder->status, $vendorOrder->status) }}</p>
                  @endif
                </div>

                <ul class="divide-y divide-line/70">
                  @foreach ($vendorOrder->items as $orderItem)
                    <li class="grid grid-cols-[64px_minmax(0,1fr)] gap-4 px-5 py-4 sm:grid-cols-[64px_minmax(0,1fr)_auto] sm:items-center sm:px-6" data-order-item>
                      <img src="{{ \App\Support\Storefront\HomepageMedia::url($orderItem->product?->primaryImage?->path) }}" alt="{{ $orderItem->product_name }}"
                        class="h-16 w-16 rounded-[14px] border border-line bg-canvas object-cover">
                      <div class="min-w-0 text-start">
                        <strong class="block text-sm font-bold leading-6 text-ink">{{ $orderItem->product_name }}</strong>
                        <span class="block text-xs leading-5 text-muted"><bdi>{{ $orderItem->quantity }}</bdi> × <bdi>{{ $money($orderItem->unit_price) }}</bdi></span>
                      </div>
                      <strong class="col-start-2 text-sm font-bold text-ink sm:col-start-auto"><bdi>{{ $money($orderItem->line_total) }}</bdi></strong>
                    </li>
                  @endforeach
                </ul>

                <dl class="grid gap-2 border-t border-line bg-canvas/50 px-5 py-4 text-sm sm:px-6">
                  <div class="flex justify-between gap-4"><dt class="text-muted">المجموع الفرعي</dt><dd class="font-semibold text-ink"><bdi>{{ $money($vendorOrder->subtotal) }}</bdi></dd></div>
                  <div class="flex justify-between gap-4"><dt class="text-muted">رسوم التوصيل</dt><dd class="font-semibold text-ink"><bdi>{{ $money($vendorOrder->delivery_fee) }}</bdi></dd></div>
                  <div class="flex justify-between gap-4"><dt class="font-bold text-ink">إجمالي المتجر</dt><dd class="font-bold text-olive"><bdi>{{ $money($vendorOrder->total) }}</bdi></dd></div>
                </dl>

                @if ($deliveryStatus || $vendorOrder->delivered_at || $vendorOrder->customer_receipt_confirmed_at)
                  <div class="flex flex-col gap-1 border-t border-line px-5 py-4 text-xs leading-5 text-muted sm:px-6" data-delivery-info>
                    @if ($deliveryStatus)
                      <p><span class="font-semibold text-ink">التوصيل:</span> {{ $deliveryStatus }}@if ($vendorOrder->deliveryDriver && $assignment->status !== 'failed') — المندوب: {{ $vendorOrder->deliveryDriver->name }}@endif</p>
                    @endif
                    @if ($vendorOrder->delivered_at)
                      <p><span class="font-semibold text-ink">تاريخ التسليم:</span> <bdi>{{ $vendorOrder->delivered_at->format('Y/m/d H:i') }}</bdi></p>
                    @endif
                    @if ($vendorOrder->customer_receipt_confirmed_at)
                      <p><span class="font-semibold text-ink">تأكيد الاستلام:</span> <bdi>{{ $vendorOrder->customer_receipt_confirmed_at->format('Y/m/d H:i') }}</bdi></p>
                    @endif
                  </div>
                @endif

                @if (in_array($vendorOrder->status, ['delivered', 'completed'], true))
                  <div class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4 sm:px-6">
                    @include('storefront.account.order-vendor-actions', ['order' => $order, 'vendorOrder' => $vendorOrder])
                  </div>
                @endif
              </section>
            @empty
              <p class="rounded-[20px] border border-line bg-surface p-5 text-sm text-muted shadow-card">لا توجد منتجات في هذا الطلب.</p>
            @endforelse
          </div>

          <div class="flex min-w-0 flex-col gap-6">
            @include('storefront.account.order-delivery-schedule')

            <section class="rounded-[20px] border border-line bg-surface p-5 text-start shadow-card" aria-labelledby="deliveryAddressTitle" data-delivery-address>
              <h2 id="deliveryAddressTitle" class="flex items-center gap-2 text-base font-bold text-ink"><i data-lucide="map-pin" class="h-4 w-4 text-copper"></i>عنوان التوصيل</h2>
              @if (in_array($address->source, [\App\Support\Orders\DeliveryAddress::SOURCE_CHECKOUT, \App\Support\Orders\DeliveryAddress::SOURCE_LEGACY_SAVED_ADDRESS], true))
                <dl class="mt-4 grid gap-2 text-sm leading-6">
                  <div><dt class="sr-only">المستلم</dt><dd class="font-semibold text-ink">{{ $address->recipientName ?? '—' }}</dd></div>
                  <div><dt class="sr-only">الهاتف</dt><dd class="text-muted"><bdi dir="ltr">{{ $address->phone ?? '—' }}</bdi></dd></div>
                  <div><dt class="sr-only">المحافظة والمدينة</dt><dd class="text-muted">{{ collect([$address->governorateName, $address->cityName])->filter()->implode('، ') ?: '—' }}</dd></div>
                  <div><dt class="sr-only">العنوان التفصيلي</dt><dd class="text-muted">{{ $address->addressLine ?? '—' }}</dd></div>
                  @if (filled($address->notes))
                    <div><dt class="sr-only">ملاحظات التوصيل</dt><dd class="text-muted">{{ $address->notes }}</dd></div>
                  @endif
                </dl>
                @unless ($address->isHistorical)
                  <p class="mt-3 text-xs leading-5 text-copper">طلب سابق لحفظ نسخة العنوان: المعروض هو العنوان المحفوظ حالياً.</p>
                @endunless
              @elseif ($address->source === \App\Support\Orders\DeliveryAddress::SOURCE_LEGACY_MISSING)
                <p class="mt-4 text-sm leading-6 text-muted">عنوان التوصيل لهذا الطلب لم يعد متوفراً.</p>
              @else
                <p class="mt-4 text-sm leading-6 text-muted">لم يُسجَّل عنوان توصيل لهذا الطلب.</p>
              @endif
            </section>

            <section class="rounded-[20px] border border-line bg-surface p-5 text-start shadow-card" aria-labelledby="paymentTitle" data-payment-summary>
              <h2 id="paymentTitle" class="flex items-center gap-2 text-base font-bold text-ink"><i data-lucide="wallet" class="h-4 w-4 text-copper"></i>الدفع</h2>
              <dl class="mt-4 grid gap-2 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted">طريقة الدفع</dt><dd class="font-semibold text-ink">{{ $paymentMethods[$order->payment_method] ?? $order->payment_method }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">حالة الدفع</dt><dd class="font-semibold text-ink" data-payment-status>{{ $paymentStatuses[$order->payment_status] ?? $order->payment_status }}</dd></div>
              </dl>
              <dl class="mt-4 grid gap-2 border-t border-line pt-4 text-sm">
                <div class="flex justify-between gap-4"><dt class="text-muted">المجموع الفرعي</dt><dd class="font-semibold text-ink"><bdi>{{ $money($order->subtotal) }}</bdi></dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">رسوم التوصيل</dt><dd class="font-semibold text-ink"><bdi>{{ $money($order->delivery_total) }}</bdi></dd></div>
                @if ((float) $order->discount_total > 0)
                  <div class="flex justify-between gap-4"><dt class="text-muted">الخصم</dt><dd class="font-semibold text-ink"><bdi>− {{ $money($order->discount_total) }}</bdi></dd></div>
                @endif
                <div class="flex justify-between gap-4 border-t border-line pt-3"><dt class="font-bold text-ink">الإجمالي</dt><dd class="text-lg font-bold text-olive" data-grand-total><bdi>{{ $money($order->grand_total) }}</bdi></dd></div>
                @if ((float) ($order->payment?->refunded_amount ?? 0) > 0)
                  <div class="flex justify-between gap-4"><dt class="text-muted">المبلغ المسترد</dt><dd class="font-semibold text-ink"><bdi>{{ $money($order->payment->refunded_amount) }}</bdi></dd></div>
                @endif
              </dl>
            </section>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>
