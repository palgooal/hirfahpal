{{--
  FE-DEL-01: the parent order's requested delivery schedule on the customer's order page. Prepared ahead of the backend:
  it renders only when the view receives $deliverySchedule = ['date' => 'Y-m-d' | Carbon, 'slot' => 'morning' |
  'afternoon' | 'evening'], and renders nothing before that.

  TEMPORARY: in the local environment, ?schedule_preview=1 shows a labelled sample so the layout can be reviewed.
--}}
@php
  $schedule = $deliverySchedule ?? null;
  $schedulePreview = $schedule === null && app()->isLocal() && request()->has('schedule_preview');
  if ($schedulePreview) {
      $schedule = ['date' => now()->addDays(5)->toDateString(), 'slot' => 'morning']; // TEMPORARY sample (local only)
  }
  $scheduleSlotLabels = ['morning' => 'صباحاً', 'afternoon' => 'بعد الظهر', 'evening' => 'مساءً'];
  $scheduleDate = filled($schedule['date'] ?? null) ? \Illuminate\Support\Carbon::parse($schedule['date']) : null;
@endphp
@if ($scheduleDate)
  <section class="rounded-[20px] border border-line bg-surface p-5 text-start shadow-card" aria-labelledby="deliveryScheduleTitle" data-delivery-schedule-summary>
    <h2 id="deliveryScheduleTitle" class="flex items-center gap-2 text-base font-bold text-ink"><i data-lucide="calendar-days" class="h-4 w-4 text-copper"></i>موعد التوصيل المطلوب</h2>
    @if ($schedulePreview)
      <p class="mt-3 rounded-[12px] border border-gold/30 bg-gold/10 px-3 py-2 text-[11px] font-semibold leading-4 text-[#7a5418]">معاينة: بيانات تجريبية مؤقتة.</p>
    @endif
    <dl class="mt-4 grid gap-2 text-sm">
      <div class="flex justify-between gap-4"><dt class="text-muted">اليوم</dt><dd class="text-end font-semibold text-ink" data-schedule-date><bdi>{{ $scheduleDate->locale('ar')->translatedFormat('l j F Y') }}</bdi></dd></div>
      <div class="flex justify-between gap-4"><dt class="text-muted">الفترة المفضلة</dt><dd class="font-semibold text-ink" data-schedule-slot>{{ $scheduleSlotLabels[$schedule['slot'] ?? ''] ?? '—' }}</dd></div>
    </dl>
    <p class="mt-4 border-t border-line pt-3 text-xs leading-5 text-muted">الموعد نفسه لكل المتاجر في هذا الطلب، ويوصل كل متجر طلبه بشكل مستقل؛ تظهر حالة كل توصيل في بطاقة المتجر.</p>
  </section>
@endif
