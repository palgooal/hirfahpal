{{--
  FE-DEL-01: a product's effective preparation time: its own preparation_days, else its store's
  (vendor_profiles.preparation_days), else "not specified". Read only from existing fields.

  Variables: $product (with vendor.profile loaded); $variant: 'chip' (cart / checkout lines) or 'card' (product page).
--}}
@php
  $variant = $variant ?? 'chip';
  $productDays = $product->preparation_days;
  $storeDays = $product->vendor?->profile?->preparation_days;
  $preparationDays = $productDays ?? $storeDays;
  $preparationLabel = \App\Support\Storefront\ArabicDays::label($preparationDays);
  $fromStore = $productDays === null && $storeDays !== null;
@endphp
@if ($variant === 'card')
  <div class="col-span-2 flex items-center gap-3 rounded-2xl border border-line bg-surface p-3" data-preparation-time data-preparation-days="{{ $preparationDays ?? '' }}">
    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-copper/10 text-copper"><i data-lucide="hourglass" class="h-4 w-4"></i></span>
    <p class="min-w-0 text-xs">
      <strong class="block">مدة التجهيز: <bdi>{{ $preparationLabel ?? 'غير محددة' }}</bdi></strong>
      <span class="text-[10px] leading-4 text-muted">
        @if ($preparationLabel === null)
          لم يحدد المتجر مدة التجهيز بعد.
        @elseif ($fromStore)
          حسب مدة التجهيز المعتادة للمتجر، قبل تسليم الطلب للتوصيل.
        @else
          تُصنع القطعة وتُجهّز يدوياً قبل تسليمها للتوصيل.
        @endif
      </span>
    </p>
  </div>
@else
  <span class="inline-flex w-fit max-w-full items-center gap-1.5 rounded-full border border-line bg-canvas px-2.5 py-1 text-[11px] font-semibold leading-4 text-muted"
    data-preparation-time data-preparation-days="{{ $preparationDays ?? '' }}">
    <i data-lucide="hourglass" class="h-3.5 w-3.5 shrink-0 text-copper" aria-hidden="true"></i>
    <span>مدة التجهيز: <bdi class="text-ink">{{ $preparationLabel ?? 'غير محددة' }}</bdi>@if ($fromStore)<span class="text-muted"> (حسب المتجر)</span>@endif</span>
  </span>
@endif
