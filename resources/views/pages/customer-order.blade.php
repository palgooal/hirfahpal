@extends('layouts.storefront')

@section('title', 'تفاصيل الطلب '.$order->number.' | حرفة')

@section('meta_description', 'تفاصيل طلبك في حرفة - المنتجات وحالة كل متجر وعنوان التوصيل والدفع')

@section('content')
    @include('storefront.account.order', ['customer' => $user])
@endsection
