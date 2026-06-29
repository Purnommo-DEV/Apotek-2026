<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Apotek Klinik') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 font-sans text-gray-900 antialiased">
    <script>
        window.App = {
            csrfToken: @json(csrf_token()),
            flash: {
                status: @json(session('status')),
                errors: @json($errors->all()),
            },
        };
    </script>

    <main class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_480px]">
        <section class="hidden bg-blue-700 px-12 py-10 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex size-11 items-center justify-center rounded bg-white text-sm font-bold text-blue-700">
                    AK
                </div>
                <div>
                    <p class="text-sm font-semibold uppercase text-blue-100">MVP Phase 1</p>
                    <p class="text-xl font-semibold">{{ config('app.name', 'Apotek Klinik') }}</p>
                </div>
            </div>

            <div class="max-w-xl">
                <p class="text-4xl font-semibold leading-tight">Sistem operasional apotek dan klinik multi cabang.</p>
                <p class="mt-5 max-w-lg text-base leading-7 text-blue-100">
                    Masuk dengan akun terdaftar untuk mengakses dashboard internal.
                </p>
            </div>

            <p class="text-sm text-blue-100">&copy; {{ date('Y') }} {{ config('app.name', 'Apotek Klinik') }}</p>
        </section>

        <section class="flex items-center justify-center px-5 py-10 sm:px-8">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <div class="flex size-10 items-center justify-center rounded bg-blue-600 text-sm font-bold text-white">
                        AK
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-blue-700">MVP Phase 1</p>
                        <p class="text-lg font-semibold">{{ config('app.name', 'Apotek Klinik') }}</p>
                    </div>
                </div>

                <div class="rounded border border-gray-200 bg-white p-6 shadow-sm sm:p-8">
                    @yield('content')
                </div>
            </div>
        </section>
    </main>

    <script src="{{ asset('js/modules/auth.js') }}"></script>
    @stack('scripts')
</body>
</html>
