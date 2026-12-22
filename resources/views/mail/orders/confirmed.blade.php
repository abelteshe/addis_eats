<x-mail::message>
# {{ $order ? "Order #{$order->id} Confirmed" : 'Your Order Is Confirmed' }}

Selam {{ $order?->user?->name ?? 'Valued Customer' }},

Your order from **{{ $order?->restaurant?->name ?? 'Addis Eats' }}** is confirmed and will be delivered to **{{ $order?->delivery_area ?? 'Bole' }}**.

@if ($order && $order->items->isNotEmpty())
<x-mail::table>
| Dish | Qty | Amount |
| :--- | :-: | ---: |
@foreach ($order->items as $item)
| {{ $item->dish?->name ?? 'Dish' }} | {{ $item->quantity }} | {{ $item->lineTotalEtb() }} |
@endforeach
</x-mail::table>

**Total: {{ $order->totalEtb() }}**
@endif

<x-mail::button :url="$order?->trackingUrl() ?? url('/')">
Track your order
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
