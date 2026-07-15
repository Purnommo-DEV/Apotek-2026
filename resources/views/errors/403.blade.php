@php($icon = 'shield')
@extends('errors.layout')

@section('code', '403')
@section('title', 'Akses tidak diizinkan')
@section('message', 'Akun Anda tidak memiliki hak akses untuk membuka halaman atau menjalankan tindakan ini.')
@section('actions')
    <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="ui-btn-primary inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-extrabold text-white">
        <x-ui.icon name="dashboard" class="size-4" />
        Kembali ke halaman utama
    </a>
    <a href="{{ url()->previous() }}" class="inline-flex items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Kembali</a>
@endsection
