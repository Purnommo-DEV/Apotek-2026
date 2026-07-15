@php($icon = 'alert-triangle')
@extends('errors.layout')

@section('code', '500')
@section('title', 'Sistem sedang mengalami kendala')
@section('message', 'Permintaan belum dapat diselesaikan. Data Anda tidak perlu dimasukkan berulang kali sebelum halaman berhasil dimuat kembali.')
@section('actions')
    <a href="{{ url()->current() }}" class="ui-btn-primary inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-extrabold text-white">
        <x-ui.icon name="repeat" class="size-4" />
        Coba lagi
    </a>
    <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="inline-flex items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Halaman utama</a>
@endsection
