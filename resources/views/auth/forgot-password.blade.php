@extends('layouts.guest')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Reset Password</h1>
        <p class="mt-2 text-sm text-gray-600">Masukkan email akun untuk menerima tautan reset.</p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5" data-auth-form>
        @csrf

        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="{{ old('email') }}"
                autocomplete="email"
                autofocus
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
        </div>

        <button
            type="submit"
            data-loading-text="Mengirim..."
            class="w-full rounded bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70"
        >
            Kirim Tautan Reset
        </button>

        <a href="{{ route('login') }}" class="block text-center text-sm font-medium text-blue-700 hover:text-blue-800">
            Kembali ke login
        </a>
    </form>
@endsection
