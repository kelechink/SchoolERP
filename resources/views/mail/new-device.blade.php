<div style="font-family: Arial, sans-serif; font-size: 15px; color: #1f2937; line-height: 1.5; max-width: 520px">
    <p>Hello {{ $user->name }},</p>
    <p>Your account was just used to sign in from a device we have not seen before:</p>
    <p style="background:#f3f4f6; padding:12px 16px; border-radius:8px">
        <strong>{{ $device->label }}</strong><br>
        {{ $device->last_seen_at->timezone(config('figureedu.timezone'))->format('l j F Y, g:ia') }} (Lagos time)<br>
        Internet address: {{ $device->ip_address }}
    </p>
    <p>If this was you, there is nothing to do.</p>
    <p><strong>If it was not you</strong>, change your password straight away and sign out of other devices:
        <a href="{{ $host }}/account/security">{{ $host }}/account/security</a>. Then tell your school administrator.</p>
    <p style="color:#6b7280; font-size:13px">This is an automatic security message from FigureEdu.</p>
</div>
