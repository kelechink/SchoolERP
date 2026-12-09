<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} · School management for Nigerian private schools</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900">
    <main class="max-w-2xl mx-auto px-6 py-24">
        <h1 class="text-3xl font-semibold">{{ config('app.name') }}</h1>
        <p class="mt-4 text-lg text-gray-700">
            Results, fees, attendance and parent communication for Nigerian nursery, primary and secondary schools.
        </p>
        <p class="mt-6 text-gray-600">
            Already using {{ config('app.name') }}? Sign in at your school's own address, for example
            <span class="font-mono">yourschool.{{ config('figureedu.domain') }}</span>.
        </p>
    </main>
</body>
</html>
