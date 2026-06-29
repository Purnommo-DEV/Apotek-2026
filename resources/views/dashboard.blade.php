@extends('layouts.app')

@section('breadcrumb', 'Dashboard')
@section('page-title', 'Dashboard')

@section('content')
    <div class="grid gap-4 md:grid-cols-3">
        <section class="rounded border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Status Akun</p>
            <p class="mt-3 text-2xl font-semibold text-gray-900">{{ auth()->user()->status->label() }}</p>
        </section>

        <section class="rounded border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Login Terakhir</p>
            <p class="mt-3 text-2xl font-semibold text-gray-900">
                {{ auth()->user()->last_login_at?->format('d/m/Y H:i') ?? '-' }}
            </p>
        </section>

        <section class="rounded border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-gray-500">Session</p>
            <p class="mt-3 text-2xl font-semibold text-gray-900">{{ config('session.lifetime') }} menit</p>
        </section>
    </div>

    <section class="mt-6 rounded border border-dashed border-gray-300 bg-white p-8 text-center">
        <h2 class="text-lg font-semibold text-gray-900">Fondasi Authentication selesai</h2>
        <p class="mx-auto mt-2 max-w-xl text-sm leading-6 text-gray-600">
            Modul berikutnya adalah Role & Permission sesuai urutan Sprint 1.
        </p>
    </section>
@endsection
