@php($tourList = auth()->check() ? app(\App\Support\Tours::class)->available(auth()->user()) : collect())
<div class="relative" x-data="{ open: false }" @keydown.escape="open = false" data-tour="help-menu">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Help"
        class="{{ ($light ?? false) ? 'border border-white/60 text-white' : 'border border-gray-300 text-gray-600 hover:text-gray-900' }} inline-flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold">?</button>
    <div x-show="open" x-cloak @click.outside="open = false" class="absolute {{ ($up ?? false) ? 'bottom-full mb-2 right-0' : 'right-0 mt-2' }} z-50 w-64 rounded-md bg-white py-2 text-sm text-gray-800 shadow-lg ring-1 ring-black/5">
        <p class="px-4 pb-1 text-xs font-semibold uppercase text-gray-500">Tours</p>
        @forelse ($tourList as $t)
            @php($href = $t->route && Route::has($t->route) && ! Str::contains(Route::getRoutes()->getByName($t->route)->uri(), '{') ? route($t->route, ['tour' => $t->key]) : null)
            @if ($t->route === request()->route()?->getName())
                <button type="button" class="block w-full px-4 py-1.5 text-left hover:bg-gray-50" @click="open = false; window.FigureTours?.start('{{ $t->key }}')">{{ $t->title }}</button>
            @elseif ($href)
                <a href="{{ $href }}" class="block px-4 py-1.5 hover:bg-gray-50">{{ $t->title }}</a>
            @else
                <span class="block px-4 py-1.5 text-gray-500">{{ $t->title }} <span class="text-xs">(opens on its page)</span></span>
            @endif
        @empty
            <p class="px-4 py-1.5 text-gray-500">No tours for your role.</p>
        @endforelse
        <div class="mt-2 border-t border-gray-100 px-4 pt-2 text-xs text-gray-600">
            Language:
            <a href="{{ route('tours.language', 'en') }}" @class(['underline', 'font-semibold' => \App\Support\Tours::lang() === 'en'])>English</a> ·
            <a href="{{ route('tours.language', 'pcm') }}" @class(['underline', 'font-semibold' => \App\Support\Tours::lang() === 'pcm'])>Pidgin</a>
        </div>
        @can('support.use')
            <a href="{{ route('support.index') }}" class="mt-1 block border-t border-gray-100 px-4 pt-2 hover:underline">Contact Figuraid support</a>
        @endcan
    </div>
</div>
