@if (session('status'))
    <div class="alert alert-success" role="status">
        <svg viewBox="0 0 20 20" class="h-5 w-5 shrink-0" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16m3.7-9.3a1 1 0 0 0-1.4-1.4L9 10.6 7.7 9.3a1 1 0 0 0-1.4 1.4l2 2a1 1 0 0 0 1.4 0z" clip-rule="evenodd"/></svg>
        <p>{{ session('status') }}</p>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-error" role="alert">
        <svg viewBox="0 0 20 20" class="h-5 w-5 shrink-0" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16M9 6a1 1 0 0 1 2 0v4a1 1 0 1 1-2 0zm1 8.5a1.2 1.2 0 1 0 0-2.4 1.2 1.2 0 0 0 0 2.4" clip-rule="evenodd"/></svg>
        <p>{{ session('error') }}</p>
    </div>
@endif
