@extends('layouts.guest')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Password Baru</h1>
        <p class="mt-2 text-sm text-gray-600">Buat password baru untuk akun Anda.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5" data-auth-form>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email', $email) }}"
                autocomplete="email"
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Password Baru</label>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="new-password"
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="password"></p>
        </div>

        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium text-gray-700">Konfirmasi Password</label>
            <input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                autocomplete="new-password"
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="password_confirmation"></p>
        </div>

        <button
            type="submit"
            data-loading-text="Menyimpan..."
            class="w-full rounded bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70"
        >
            Simpan Password
        </button>
    </form>
@endsection
