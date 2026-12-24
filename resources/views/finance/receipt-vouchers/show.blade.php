@extends('layouts.admin')

@section('title', 'Receipt Voucher Details')

@section('content')
    <livewire:finance.receipt-voucher-detail :id="$id" />
@endsection
