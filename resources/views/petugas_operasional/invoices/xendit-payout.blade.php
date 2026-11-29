@extends('layouts.workspace')

@section('title', 'Transfer ke Vendor')
@section('breadcrumb', 'PENGANGKUTAN / PEMBAYARAN VENDOR')

@section('content')
    @include('petugas_operasional.invoices.partials.xendit-payout-form')
@endsection
