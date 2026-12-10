@auth
    @php($tourPayload = app(\App\Support\Tours::class)->payload(auth()->user(), request()->route()?->getName()))
    @if ($tourPayload['here'])
        <script nonce="{{ Vite::cspNonce() }}">window.FigureToursData = @json($tourPayload);</script>
    @endif
@endauth
