@php
    $campusGroups = app(\App\Services\Campus\CampusGroups::class);
    $campuses = ! $isPlatform && auth()->user()?->group_person ? $campusGroups->campuses($currentSchool) : collect();
@endphp
@if ($campuses->count() > 1)
    <div x-data="{ campus: false }" class="relative px-3 pt-3" data-tour="campus-switch">
        <button type="button" @click="campus = ! campus" class="flex w-full items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-left text-xs text-indigo-100 ring-1 ring-inset ring-white/10 hover:bg-white/10" :aria-expanded="campus">
            <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6" /></svg>
            <span class="flex-1 truncate"><span class="block text-[10px] uppercase tracking-wide text-indigo-300">Campus</span>{{ $currentSchool->campusLabel() }}</span>
            <svg viewBox="0 0 20 20" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4" /></svg>
        </button>
        <div x-show="campus" x-cloak @click.outside="campus = false" class="absolute inset-x-3 z-10 mt-1 overflow-hidden rounded-lg bg-white py-1 text-sm text-gray-700 shadow-lg ring-1 ring-black/5">
            @foreach ($campuses as $c)
                @if ($c->id === $currentSchool->id)
                    <div class="flex items-center justify-between px-3 py-2 font-medium text-indigo-700">{{ $c->campusLabel() }}<span class="text-xs">current</span></div>
                @else
                    <form method="POST" action="{{ route('campus.switch', $c->slug) }}">@csrf
                        <button class="block w-full px-3 py-2 text-left hover:bg-gray-50">{{ $c->campusLabel() }}</button>
                    </form>
                @endif
            @endforeach
            @if ($campusGroups->canViewGroup(auth()->user()))
                <a href="{{ route('campus.dashboard') }}" class="block border-t border-gray-100 px-3 py-2 text-indigo-700 hover:bg-gray-50">All campuses overview</a>
            @endif
        </div>
    </div>
@endif
