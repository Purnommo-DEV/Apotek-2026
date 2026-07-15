@php($icon = 'activity')
@extends('errors.layout')

@section('code', '419')
@section('title', 'Sesi Anda telah berakhir')
@section('message', 'Demi keamanan, sesi yang tidak aktif akan ditutup. Masuk kembali lalu ulangi tindakan terakhir Anda.')
@section('actions')
    <a href="{{ route('login') }}" class="ui-btn-primary inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-extrabold text-white">
        <x-ui.icon name="shield" class="size-4" />
        Masuk kembali
    </a>
@endsection
