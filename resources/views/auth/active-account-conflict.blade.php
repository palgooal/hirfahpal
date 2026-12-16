@extends('layouts.storefront')

@section('title', 'تسجيل الخروج مطلوب | حرفة')

@section('content')
    <main class="bg-canvas px-4 py-12 sm:py-20">
        <section class="mx-auto max-w-xl rounded-[20px] border border-line bg-surface p-6 text-center shadow-card sm:p-10" role="alert">
            <h1 class="text-2xl font-bold leading-9 text-ink">لا يمكن إنشاء حساب جديد أثناء تسجيل الدخول</h1>
            <p class="mt-3 text-sm leading-7 text-muted">لديك جلسة تسجيل دخول نشطة. سجّل الخروج من حسابك الحالي قبل إنشاء حساب من نوع آخر.</p>

            <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="{{ route($dashboardRoute) }}" class="inline-flex h-12 items-center justify-center rounded-[14px] border border-line px-5 text-sm font-bold text-ink transition-colors hover:bg-canvas">العودة إلى حسابي</a>
                <form method="POST" action="{{ route('account-conflict.logout') }}">
                    @csrf
                    <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
                    <button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-[14px] bg-olive px-5 text-sm font-bold text-surface transition-colors hover:bg-olive-hover sm:w-auto">تسجيل الخروج</button>
                </form>
            </div>
        </section>
    </main>
@endsection
