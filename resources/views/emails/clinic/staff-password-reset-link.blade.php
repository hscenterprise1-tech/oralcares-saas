<x-mail::message>
# Hi {{ $user->name }},

{{ $requestedBy }} at **{{ $clinicName }}** asked for a link that lets you choose a new password.

<x-mail::button :url="$resetUrl">
Choose a new password
</x-mail::button>

The link works once and expires in {{ \App\ClinicPasswordTokenPurpose::Reset->lifetimeInMinutes() }} minutes. If you did not expect this, ignore this email: your password stays as it is.

Thanks,<br>
{{ $clinicName }}
</x-mail::message>
