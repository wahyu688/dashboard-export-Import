<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-dvh place-items-center px-4 py-10">
    <main class="w-full max-w-sm">
        <h1 class="text-2xl font-semibold text-navy">{{ config('app.name') }}</h1>
        <p class="mt-1 mb-6 text-muted">Masuk dengan akun yang diberikan pengelola.</p>

        <form method="POST" action="{{ route('login') }}" class="panel space-y-5 p-6">
            @csrf
            <x-field name="email" label="Email">
                <x-input name="email" type="email" autocomplete="username" required autofocus />
            </x-field>
            <x-field name="password" label="Password">
                <input id="password" name="password" type="password" autocomplete="current-password" required class="input"
                    aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
            </x-field>
            <button class="btn btn-primary w-full" data-busy="Memeriksa...">Masuk</button>
        </form>
    </main>
</body>
</html>
