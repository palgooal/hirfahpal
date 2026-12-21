{{--
  FE-DEL-01: one vendor group's preparation time in the cart and checkout: the longest effective preparation time of its
  lines, since the vendor hands its whole sub-order to delivery at once. A line without any preparation time is never
  counted as zero days: while one exists, the value is shown only as the longest *specified* time, never as the
  group's maximum.

  Variables: $items (the group's cart items); $effectivePreparationDays (fn (Product): ?int).
--}}
@php
  $groupDays = $items->map(fn ($item) => $effectivePreparationDays($item->product));
  $groupPreparationDays = $groupDays->filter(fn ($days) => $days !== null)->max();
  $groupHasUnknown = $groupDays->contains(fn ($days) => $days === null);
@endphp
<div class="flex items-start gap-2 border-t border-line/70 bg-surface px-4 py-3 text-start text-xs leading-5 text-muted sm:px-5"
  data-vendor-preparation data-preparation-days="{{ $groupPreparationDays ?? '' }}" data-preparation-incomplete="{{ $groupHasUnknown ? 'true' : 'false' }}">
  <i data-lucide="package-check" class="mt-0.5 h-4 w-4 shrink-0 text-olive" aria-hidden="true"></i>
  <p>
    @if ($groupPreparationDays !== null && ! $groupHasUnknown)
      يجهّز هذا التاجر طلبه خلال <strong class="font-bold text-ink"><bdi>{{ \App\Support\Storefront\ArabicDays::label($groupPreparationDays) }}</bdi></strong> قبل تسليمه للتوصيل.
    @elseif ($groupPreparationDays !== null)
      أطول مدة تجهيز محددة لدى هذا التاجر: <strong class="font-bold text-ink"><bdi>{{ \App\Support\Storefront\ArabicDays::label($groupPreparationDays) }}</bdi></strong>.
      <span class="block">بعض المنتجات بلا مدة تجهيز محددة، فلا تمثل هذه المدة الحد الأقصى لطلب هذا التاجر.</span>
    @else
      لم يحدد هذا التاجر مدة التجهيز لهذه المنتجات.
    @endif
  </p>
</div>
