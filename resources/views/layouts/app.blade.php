<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'File Uploads')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script src="https://js.pusher.com/7.0/pusher.min.js"></script>

    @stack('styles')
</head>
<body>
@yield('content')

@stack('scripts')
</body>
</html>
