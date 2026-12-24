@extends('layouts.admin')

@section('title', 'Edit Receipt Voucher')

@section('content')
    <livewire:finance.receipt-voucher-form :id="$id" />
@endsection
