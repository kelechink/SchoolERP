<x-page :title="'Edit '.$student->fullName()" width="max-w-4xl">
    <form method="POST" action="{{ route('students.update', $student) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf @method('PUT')
        <x-card>@include('students._form')</x-card>
        <x-primary-button>Save</x-primary-button>
    </form>
</x-page>
