@extends('layouts.app')

@section('title', 'New Reconciliation | '.config('dashboard.barangay_name'))
@section('page-title', 'New Reconciliation')
@section('page-subtitle', 'Set up a digital or scanned LandBank statement for review.')

@section('content')
    @include('bank-reconciliation.partials.new-period-modal', ['dedicatedPage' => true])
@endsection
