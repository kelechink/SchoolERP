@auth
    @php($tourPayload = app(\App\Support\Tours::class)->payload(auth()->user(), request()->route()?->getName()))
    @if ($tourPayload['here'])
        <script>window.FigureToursData = @json($tourPayload);</script>
    @endif
@endauth
