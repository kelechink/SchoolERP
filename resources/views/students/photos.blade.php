<x-page title="Student photos">
    <p class="text-sm text-gray-600">{{ number_format($missing) }} active students have no photo yet. Photos appear on the student's record, ID card and report card.</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card title="Upload many at once" subtitle="Name each file with the admission number, e.g. GHS-2026-0001.jpg (slashes become dashes). Up to 200 files, each under 2 MB." class="lg:col-span-1">
            <form method="POST" action="{{ route('students.photos.bulk') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="text-sm" aria-label="Photos" required>
                <x-input-error :messages="array_merge($errors->get('photos'), $errors->get('photos.*') ? collect($errors->get('photos.*'))->flatten()->unique()->all() : [])" />
                <x-primary-button>Upload photos</x-primary-button>
            </form>
        </x-card>

        <x-card title="Photo day, class by class" subtitle="On a phone, tap a child's picture to take a new one with the camera. It is saved straight away." class="lg:col-span-2">
            <form method="GET" class="mb-4 flex gap-2">
                <select name="arm" class="rounded-md border-gray-300 text-sm" aria-label="Class" data-autosubmit>
                    @foreach ($arms as $id => $label)<option value="{{ $id }}" @selected($armId == $id)>{{ $label }}</option>@endforeach
                </select>
                <noscript><x-secondary-button type="submit">Show</x-secondary-button></noscript>
            </form>

            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4">
                @forelse ($students as $s)
                    <div x-data="photoTile('{{ route('students.photo.store', $s) }}', {{ $s->photo_path ? "'".route('students.photo', $s)."'" : 'null' }})" class="text-center text-sm">
                        <label class="relative mx-auto block h-28 w-24 cursor-pointer overflow-hidden rounded-md border-2 border-dashed border-gray-300 bg-gray-50 hover:border-indigo-500">
                            <template x-if="url"><img :src="url" alt="" class="h-full w-full object-cover"></template>
                            <span x-show="!url" class="flex h-full items-center justify-center text-xs text-gray-500">Tap to add photo</span>
                            <span x-show="busy" x-cloak class="absolute inset-0 flex items-center justify-center bg-white/70 text-xs">Saving…</span>
                            <input type="file" accept="image/*" capture="user" class="sr-only" @change="upload($event)" aria-label="Photo of {{ $s->fullName() }}">
                        </label>
                        <p class="mt-1 truncate font-medium">{{ $s->fullName() }}</p>
                        <p class="text-xs text-gray-500">{{ $s->admission_no }}</p>
                        <p x-show="error" x-text="error" x-cloak class="text-xs text-red-700"></p>
                    </div>
                @empty
                    <p class="col-span-full text-gray-500">No students in this class.</p>
                @endforelse
            </div>
        </x-card>
    </div>

    @push('scripts')
    <script nonce="{{ Vite::cspNonce() }}">
        // Phone photos are several MB: shrink to 600px on the longest side first.
        function photoTile(action, url) {
            return {
                url, busy: false, error: '',
                async upload(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    this.busy = true; this.error = '';
                    try {
                        const blob = await shrink(file, 600);
                        const body = new FormData();
                        body.append('photo', blob, 'photo.jpg');
                        const res = await fetch(action, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                        if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || 'Could not save the photo.');
                        this.url = (await res.json()).url;
                    } catch (err) { this.error = err.message; }
                    this.busy = false;
                    e.target.value = '';
                },
            };
        }
        function shrink(file, max) {
            return new Promise((resolve, reject) => {
                const img = new Image();
                img.onload = () => {
                    const scale = Math.min(1, max / Math.max(img.width, img.height));
                    const c = document.createElement('canvas');
                    c.width = Math.round(img.width * scale); c.height = Math.round(img.height * scale);
                    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                    c.toBlob((b) => b ? resolve(b) : reject(new Error('Could not read the photo.')), 'image/jpeg', 0.85);
                    URL.revokeObjectURL(img.src);
                };
                img.onerror = () => reject(new Error('That file is not a photo.'));
                img.src = URL.createObjectURL(file);
            });
        }
    </script>
    @endpush
</x-page>
