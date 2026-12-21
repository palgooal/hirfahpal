{{--
  FE-DEL-01: the parent order's requested delivery schedule — one date and one preferred time slot (morning, afternoon,
  evening) that every vendor sub-order inherits; each vendor still delivers independently.

  Modes ($scheduleMode, decided in storefront/checkout/index.blade.php):
  - live:    the backend passes $deliveryScheduling; the fields carry their names and are submitted with the order
             (requested_delivery_date = Y-m-d, delivery_time_slot = morning|afternoon|evening).
  - preview: local environment only, no backend data yet; the fields have NO name (nothing is submitted), the dates come
             from resources/js/storefront-delivery-schedule-mock.js, and the section is labelled as a preview.
  The section is not rendered at all in any other case, so the operational checkout is unchanged.
--}}
@php
  $scheduleLive = $scheduleMode === 'live';
  $scheduleSlots = [
      'morning' => ['label' => 'صباحاً', 'hint' => 'الفترة الصباحية', 'icon' => 'sunrise'],
      'afternoon' => ['label' => 'بعد الظهر', 'hint' => 'فترة الظهيرة', 'icon' => 'sun'],
      'evening' => ['label' => 'مساءً', 'hint' => 'الفترة المسائية', 'icon' => 'sunset'],
  ];
  $slotRanges = collect($deliveryScheduling['slots'] ?? [])->pluck('range', 'key');
  $selectedSlot = $scheduleLive ? old('delivery_time_slot') : null;
@endphp
<section data-delivery-schedule data-schedule-config='@json($scheduleConfig)'
  class="rounded-[20px] border border-line bg-surface p-5 shadow-card transition-colors sm:p-6" aria-labelledby="deliveryScheduleTitle">
  <div class="flex flex-col gap-2 border-b border-line pb-5 text-start sm:flex-row sm:items-start sm:justify-between">
    <div>
      <h2 id="deliveryScheduleTitle" class="text-[22px] font-semibold leading-8 text-ink">موعد التوصيل</h2>
      <p class="mt-1 text-sm leading-6 text-muted">اختر يوماً واحداً وفترة مفضلة لطلبك كله. يلتزم كل تاجر بهذا الموعد، ويُوصَل طلبه الفرعي بشكل مستقل.</p>
    </div>
    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-olive/10 text-olive">
      <i data-lucide="calendar-days" class="h-5 w-5"></i>
    </span>
  </div>

  @unless ($scheduleLive)
    <p class="mt-5 flex items-start gap-2 rounded-[14px] border border-gold/30 bg-gold/10 px-4 py-3 text-start text-xs font-semibold leading-5 text-[#7a5418]" data-schedule-preview-notice>
      <i data-lucide="flask-conical" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></i>
      <span>معاينة للواجهة فقط: المواعيد المعروضة بيانات تجريبية مؤقتة، ولا يُرسل الموعد مع الطلب ولا يمنع إتمامه.</span>
    </p>
  @endunless

  <p class="mt-5 flex items-start gap-2 text-start text-sm leading-6 text-muted" data-schedule-preparation-note>
    <i data-lucide="hourglass" class="mt-1 h-4 w-4 shrink-0 text-copper" aria-hidden="true"></i>
    {{-- Information only: the earliest selectable date is decided by the backend (see the handover), not here. --}}
    @if ($orderPreparationDays === null)
      <span>لم تُحدَّد مدة تجهيز لمنتجات طلبك.</span>
    @elseif ($orderPreparationIncomplete)
      <span>أطول مدة تجهيز محددة في طلبك: <strong class="font-bold text-ink"><bdi>{{ \App\Support\Storefront\ArabicDays::label($orderPreparationDays) }}</bdi></strong>. بعض المنتجات بلا مدة تجهيز محددة، فلا تمثل هذه المدة الحد الأقصى لطلبك.</span>
    @else
      <span>أطول مدة تجهيز في طلبك: <strong class="font-bold text-ink"><bdi>{{ \App\Support\Storefront\ArabicDays::label($orderPreparationDays) }}</bdi></strong>.</span>
    @endif
  </p>

  <div class="mt-5 grid gap-5 md:grid-cols-[minmax(0,1fr)_minmax(220px,250px)] md:items-start">
    {{-- Calendar: the month grid is drawn by resources/js/storefront-delivery-schedule.js; the skeleton below is its
         loading state until the schedule data is ready. --}}
    <div class="@container min-w-0 rounded-[16px] border border-line bg-canvas p-3 sm:p-4" data-schedule-calendar>
      <div class="flex items-center justify-between gap-3" data-calendar-nav>
        <button type="button" data-calendar-prev disabled
          class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-line bg-surface text-ink transition-colors hover:border-olive/50 disabled:cursor-not-allowed disabled:opacity-40"
          aria-label="الشهر السابق"><i data-lucide="chevron-right" class="h-4 w-4 ltr:rotate-180"></i></button>
        <strong data-calendar-month class="min-w-0 truncate text-base font-bold leading-6 text-ink" aria-live="polite">
          <span class="inline-block h-4 w-28 animate-pulse rounded-full bg-line align-middle motion-reduce:animate-none"></span>
        </strong>
        <button type="button" data-calendar-next disabled
          class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-line bg-surface text-ink transition-colors hover:border-olive/50 disabled:cursor-not-allowed disabled:opacity-40"
          aria-label="الشهر التالي"><i data-lucide="chevron-left" class="h-4 w-4 ltr:rotate-180"></i></button>
      </div>

      <div data-calendar-weekdays class="mt-3 grid grid-cols-7 gap-1 text-center text-[11px] font-semibold leading-4 text-muted" aria-hidden="true"></div>

      <div data-schedule-loading class="mt-2 grid grid-cols-7 gap-1" role="status" aria-label="جارٍ تحميل مواعيد التوصيل">
        @for ($cell = 0; $cell < 35; $cell++)
          <span class="aspect-square min-h-9 animate-pulse rounded-xl bg-line/60 motion-reduce:animate-none"></span>
        @endfor
      </div>

      <div data-calendar-grid class="mt-2 hidden grid-cols-7 gap-1" role="group" aria-labelledby="deliveryScheduleTitle"></div>

      <div data-schedule-empty hidden class="mt-3 rounded-[14px] border border-dashed border-line bg-surface px-4 py-6 text-center">
        <i data-lucide="calendar-x-2" class="mx-auto h-6 w-6 text-muted" aria-hidden="true"></i>
        <p class="mt-2 text-sm font-bold leading-6 text-ink">لا توجد مواعيد توصيل متاحة حالياً</p>
        <p class="mt-1 text-xs leading-5 text-muted">جرّب لاحقاً أو راجع المنتجات ذات مدة التجهيز الطويلة في سلتك.</p>
      </div>

      <ul data-calendar-legend class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line/70 pt-3 text-[11px] leading-4 text-muted">
        <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-[4px] bg-olive"></span>اليوم المختار</li>
        <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-[4px] border border-line bg-surface"></span>متاح</li>
        <li class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-[4px] border border-dashed border-muted/50"></span>غير متاح</li>
      </ul>
      <input type="hidden" data-schedule-date @if ($scheduleLive) name="requested_delivery_date" value="{{ old('requested_delivery_date') }}" @endif>
    </div>

    <fieldset class="min-w-0" data-schedule-slots @if ($scheduleLive) @error('delivery_time_slot') aria-invalid="true" @enderror @endif>
      <legend class="mb-3 text-sm font-bold leading-6 text-ink">الفترة المفضلة</legend>
      <div class="grid gap-3 sm:grid-cols-3 md:grid-cols-1">
        @foreach ($scheduleSlots as $slotKey => $slot)
          <label class="group relative flex cursor-pointer items-center gap-3 rounded-[16px] border border-line bg-surface p-3 text-start transition-colors hover:border-olive/50 has-[:checked]:border-olive has-[:checked]:bg-olive/5 has-[:checked]:shadow-card has-[:disabled]:cursor-not-allowed has-[:disabled]:border-dashed has-[:disabled]:bg-canvas has-[:disabled]:opacity-60 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-olive/40"
            data-slot-option="{{ $slotKey }}">
            <input type="radio" class="sr-only" value="{{ $slotKey }}" data-schedule-slot @if ($scheduleLive) name="delivery_time_slot" @else name="delivery_time_slot_preview" form="deliverySchedulePreviewForm" @endif
              @checked($selectedSlot === $slotKey)>
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-copper/10 text-copper group-has-[:checked]:bg-olive group-has-[:checked]:text-surface">
              <i data-lucide="{{ $slot['icon'] }}" class="h-5 w-5"></i>
            </span>
            <span class="min-w-0">
              <strong class="block text-sm font-bold leading-6 text-ink">{{ $slot['label'] }}</strong>
              <span class="block text-xs leading-5 text-muted" data-slot-hint>@if ($slotRanges->get($slotKey))<bdi>{{ $slotRanges->get($slotKey) }}</bdi>@else{{ $slot['hint'] }}@endif</span>
            </span>
            <span data-slot-unavailable hidden class="ms-auto shrink-0 rounded-full border border-line bg-surface px-2 py-0.5 text-[10px] font-bold text-muted">غير متاحة</span>
          </label>
        @endforeach
      </div>
    </fieldset>
  </div>

  <div class="mt-5 flex items-start gap-3 rounded-[16px] border border-line bg-canvas p-4 text-start" data-schedule-summary-box>
    <i data-lucide="calendar-check" class="mt-0.5 h-5 w-5 shrink-0 text-olive" aria-hidden="true"></i>
    <div class="min-w-0">
      <span class="block text-xs font-semibold leading-5 text-muted">موعد التوصيل المطلوب</span>
      <strong data-selected-schedule class="mt-0.5 block text-sm font-bold leading-6 text-ink" aria-live="polite">لم يتم الاختيار بعد</strong>
    </div>
  </div>

  @php($scheduleServerError = $scheduleLive ? ($errors->first('requested_delivery_date') ?: $errors->first('delivery_time_slot')) : null)
  <p id="deliveryScheduleError" data-schedule-error role="alert"
    class="mt-4 {{ $scheduleServerError ? '' : 'hidden' }} rounded-[14px] border border-[#A13D2B]/30 bg-[#A13D2B]/10 px-4 py-3 text-start text-sm font-semibold leading-6 text-[#A13D2B]">{{ $scheduleServerError }}</p>
</section>
