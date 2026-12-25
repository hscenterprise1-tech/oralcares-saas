<x-mail::message>
# Reset your password

Hi {{ $user->name }},

Someone asked to reset the password for your clinic portal account. If it was you, enter this code on the page where you asked for it.

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

The code works once and expires in 10 minutes. Never share it with anyone. If you didn't ask for it, you can ignore this email and your password will stay the same.
</x-mail::message>
