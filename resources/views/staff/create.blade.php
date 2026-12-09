<x-page title="Add staff" width="max-w-4xl">
    <form method="POST" action="{{ route('staff.store') }}" class="space-y-6">
        @csrf
        <x-card>@include('staff._form')</x-card>
        <x-card title="Login (optional)" subtitle="Tick roles to give this person a login; they get an email invite.">
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach ($roles as $key => $label)
                    @if ($key !== 'proprietor' || auth()->user()->hasRole('proprietor'))
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="roles[]" value="{{ $key }}" class="rounded border-gray-300" @checked(in_array($key, old('roles', [])))> {{ $label }}</label>
                    @endif
                @endforeach
            </div>
        </x-card>
        <x-primary-button>Add</x-primary-button>
    </form>
</x-page>
