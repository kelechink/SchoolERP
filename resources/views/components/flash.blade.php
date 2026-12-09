@if (session('status'))
    <p class="rounded-md bg-green-50 p-3 text-sm text-green-800" role="status">{{ session('status') }}</p>
@endif
@if (session('error'))
    <p class="rounded-md bg-red-50 p-3 text-sm text-red-800" role="alert">{{ session('error') }}</p>
@endif
