@php($icon = 'search')
@extends('errors.layout')

@section('code', '404')
@section('title', 'Halaman tidak ditemukan')
@section('message', 'Alamat yang dibuka tidak tersedia, sudah dipindahkan, atau tidak lagi dapat diakses.')
@section('actions')
    <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="ui-btn-primary inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-extrabold text-white">
        <x-ui.icon name="dashboard" class="size-4" />
        Buka halaman utama
    </a>
    <a href="{{ url()->previous() }}" class="inline-flex items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Kembali</a>
@endsection
