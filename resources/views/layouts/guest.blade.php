<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 px-4 font-sans">
    {{ $slot }}
</body>
</html>
