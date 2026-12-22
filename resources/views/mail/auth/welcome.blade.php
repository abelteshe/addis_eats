<x-mail::message>
# Welcome to Addis Eats

Selam {{ $user->name }},

Your Addis Eats customer account is ready. Browse restaurants across Bole, Kazanchis, Piassa, and CMC and place orders anytime.

<x-mail::button :url="rtrim((string) config('app.url'), '/') . '/restaurants'">
Browse Restaurants
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
