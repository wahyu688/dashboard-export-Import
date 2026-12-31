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
        <h1 class="page-title">{{ config('app.name') }}</h1>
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

        @if ($demoRoles)
            <form method="POST" action="{{ route('login.demo') }}" class="mt-6">
                @csrf
                <h2 class="mb-2 font-medium">Masuk sebagai akun demo</h2>
                <div class="grid grid-cols-3 gap-2">
                    @foreach ($demoRoles as $role)
                        <button name="role" value="{{ $role->value }}" class="btn px-2">{{ $role->label() }}</button>
                    @endforeach
                </div>
                <p class="mt-2 text-sm text-muted">Tanpa password. Hanya muncul di komputer lokal.</p>
            </form>
        @endif
    </main>
</body>
</html>
