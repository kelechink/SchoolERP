<x-page :title="'Edit '.$guardian->name" width="max-w-3xl">
    <form method="POST" action="{{ route('guardians.update', $guardian) }}">
        @csrf @method('PUT')
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="title" label="Title" :value="$guardian->title" />
                <x-field name="name" label="Full name" :value="$guardian->name" required />
                <x-field name="phone" label="Phone (WhatsApp)" type="tel" :value="\App\Support\Phone::local($guardian->phone)" required />
                <x-field name="alt_phone" label="Other phone" type="tel" :value="\App\Support\Phone::local($guardian->alt_phone)" />
                <x-field name="email" label="Email" type="email" :value="$guardian->email" />
                <x-field name="occupation" label="Occupation" :value="$guardian->occupation" />
                <x-field name="address" label="Address" :value="$guardian->address" class="sm:col-span-2" />
            </div>
            <div class="mt-4"><x-primary-button>Save</x-primary-button></div>
        </x-card>
    </form>
</x-page>
