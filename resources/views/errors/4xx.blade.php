@php([$heading, $text] = match ($exception->getStatusCode()) {
    403 => ['Anda tidak punya akses ke halaman ini', 'Halaman ini hanya untuk peran tertentu.'],
    404 => ['Halaman tidak ditemukan', 'Alamatnya mungkin salah, atau datanya sudah tidak ada.'],
    413 => ['File terlalu besar', 'Paling besar 5 MB.'],
    419 => ['Sesi sudah berakhir', 'Muat ulang halaman sebelumnya, lalu coba lagi.'],
    default => ['Permintaan tidak bisa diproses', 'Kembali ke daftar data, lalu coba lagi.'],
})
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }} | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-dvh place-items-center px-4">
    <main class="max-w-md">
        <p class="text-muted">Kode {{ $exception->getStatusCode() }}</p>
        <h1 class="mt-1 text-2xl font-semibold">{{ $heading }}</h1>
        <p class="mt-2 mb-6">{{ $text }}</p>
        <a class="btn btn-primary" href="{{ url('/') }}">Ke daftar data</a>
    </main>
</body>
</html>
