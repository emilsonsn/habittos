@extends('layout')
@section('title', 'Cartões de crédito')
@section('content')
    <livewire:credit-cards :workspace-id="$workspace->id" :month="$month" />
@endsection
