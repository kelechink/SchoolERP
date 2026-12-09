<x-page :title="'Edit '.$member->fullName()" width="max-w-4xl">
    <form method="POST" action="{{ route('staff.update', $member) }}" class="space-y-6">
        @csrf @method('PUT')
        <x-card>@include('staff._form')</x-card>
        <x-primary-button>Save</x-primary-button>
    </form>
</x-page>
