<ol class="space-y-3">
    @foreach ($ticket->messages as $msg)
        <li @class(['rounded-lg p-3 text-sm max-w-2xl', 'bg-indigo-50 ml-auto' => $msg->from_figuraid === $figuraidSide, 'bg-white shadow-sm' => $msg->from_figuraid !== $figuraidSide])>
            <p class="text-xs text-gray-500">
                {{ $msg->from_figuraid ? config('figureedu.support.contact_name').($msg->is_ai ? ' (AI assistant)' : ($msg->user ? ' ('.$msg->user->name.')' : '')) : ($msg->user?->name ?? 'School') }}
                · {{ $msg->created_at->timezone(config('figureedu.timezone'))->format('j M, H:i') }}
            </p>
            <p class="mt-1 whitespace-pre-line text-gray-900">{{ $msg->body }}</p>
            @if ($msg->attachment_path)
                <a href="{{ $attachmentUrl($msg) }}" class="mt-2 inline-block text-xs text-indigo-700 underline">{{ $msg->attachment_name }}</a>
            @endif
        </li>
    @endforeach
</ol>
