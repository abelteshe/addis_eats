# Laravel 13: WebSockets and Real-Time --- Simple Beginner Guide

## What you will build

Imagine a customer orders food in **Addis Eats**. The order status is
`pending`. The restaurant accepts it, so the status becomes `accepted`.
The customer wants to see that change immediately without refreshing the
page.

That is **real-time communication**: the server sends new information to
the application as soon as something happens.

This guide follows the topics in your Day 66 WebSockets & Real-Time
slide deck and uses a simple Laravel order-tracking example. The
examples are intended for your Laravel 13 project. The deck links to
Laravel 11 documentation, so check the documentation matching your
installed packages for version-specific installation details.

------------------------------------------------------------------------

# 1. HTTP versus WebSocket

## Normal HTTP

A normal HTTP API works like this:

1.  The frontend asks the server for data.
2.  Laravel processes the request.
3.  Laravel sends a response.
4.  The request finishes.

Example request:

``` http
GET /api/v1/orders/25
```

Example response:

``` json
{
  "id": 25,
  "status": "pending"
}
```

If the order changes five seconds later, the browser does not
automatically know. It must request the order again.

## Polling: asking again and again

A simple frontend can ask every five seconds:

``` javascript
setInterval(async () => {
    const response = await fetch('/api/v1/orders/25');
    const order = await response.json();

    console.log('Current status:', order.status);
}, 5000);
```

This is called **polling**.

Polling is easy and can be suitable for slowly changing information. But
it creates repeated requests even when nothing has changed, and the
customer may wait until the next request to see an update.

## WebSocket: keep the connection open

A WebSocket connection stays open after the initial connection. The
server can send an update whenever something changes, and the client can
also send messages.

``` text
Customer browser  <------ open connection ------>  WebSocket server

Restaurant changes order status
              |
              v
Laravel broadcasts "order status changed"
              |
              v
Customer browser receives the event
              |
              v
Screen changes to "Accepted"
```

**Remember this simple comparison:**

-   HTTP polling: "Has my order changed? Has my order changed?"
-   WebSocket: "Keep this connection open and tell me when my order
    changes."

WebSockets are useful for chat, live order tracking, typing indicators,
presence, and live location.

------------------------------------------------------------------------

# 2. Four ways to deliver updates

  -----------------------------------------------------------------------
  Method                  How it works            Good use
  ----------------------- ----------------------- -----------------------
  Polling                 Client asks repeatedly  Data that changes
                                                  slowly

  Long polling            Client asks; server     Legacy near-live
                          waits until data or     updates
                          timeout                 

  Server-Sent Events      Server sends updates    One-way live feeds
  (SSE)                   over a held HTTP        
                          connection              

  WebSockets              Client and server can   Chat, presence, live
                          both send over one open location
                          connection              
  -----------------------------------------------------------------------

Do not use WebSockets just because they sound modern.

-   A restaurant menu that changes twice a day probably needs ordinary
    HTTP and caching.
-   A live feed that only goes from server to browser may work well with
    SSE.
-   Chat needs two-way communication, so WebSockets are a natural
    choice.
-   Addis Eats can use WebSockets for live order tracking and driver
    presence.

WebSockets require a separate long-running server process to operate.
Use them when the benefit is worth the extra complexity.

------------------------------------------------------------------------

# 3. Laravel's three important tools

  -----------------------------------------------------------------------
  Tool                                Simple responsibility
  ----------------------------------- -----------------------------------
  Laravel Broadcasting                Sends an event to a channel

  Laravel Reverb                      Runs the WebSocket server

  Laravel Echo                        Frontend JavaScript library that
                                      connects, subscribes, and listens
  -----------------------------------------------------------------------

A Laravel **event** describes what happened. Broadcasting delivers it to
connected clients.

Think of Reverb as the communication station that keeps WebSocket
connections open. Think of Echo as the frontend listener.

------------------------------------------------------------------------

# 4. Build a simple order-status broadcast

We will create an event named `OrderStatusChanged`. When an order's
status changes, Laravel will send a small message containing the order
ID and its new status.

## Step 1 --- Install broadcasting

From your Laravel project directory, run:

``` bash
php artisan install:broadcasting
```

Follow the prompts and select Laravel Reverb if the installer asks which
broadcasting driver to use.

The installer may add or update broadcasting configuration and frontend
files. Review the generated files instead of overwriting existing
customizations.

Run migrations if required by your project:

``` bash
php artisan migrate
```

## Step 2 --- Configure `.env`

The installer may add Reverb settings similar to these:

``` env
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=your-app-id
REVERB_APP_KEY=your-app-key
REVERB_APP_SECRET=your-app-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
```

The frontend also needs public connection settings. The installer
commonly adds variables similar to:

``` env
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Important:

-   Keep `REVERB_APP_SECRET` on the server.
-   Never expose secrets through `VITE_` variables.
-   In production, use HTTPS/WSS and the correct public host and proxy
    configuration.
-   Do not commit real secrets to a public repository.

## Step 3 --- Create the event

Run:

``` bash
php artisan make:event OrderStatusChanged
```

Open `app/Events/OrderStatusChanged.php` and use this example:

``` php
<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Order $order
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("orders.{$this->order->id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.status';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'status' => $this->order->status,
        ];
    }
}
```

### Understand the code

-   `implements ShouldBroadcast`: tells Laravel that this event should
    be broadcast.
-   `broadcastOn()`: chooses the channel that receives the event.
-   `PrivateChannel`: means the client must be authorized before
    listening.
-   `broadcastAs()`: gives the event a short client-facing name.
-   `broadcastWith()`: controls exactly what data leaves the server.

We intentionally send only:

``` json
{
  "id": 25,
  "status": "accepted"
}
```

Do not broadcast the entire order model. It may contain a customer's
phone number, address, internal fields, or other information the browser
does not need.

If your Order model stores status as a PHP enum, convert it to its
string value in `broadcastWith()` (for example,
`$this->order->status->value`).

## Step 4 --- Dispatch the event after updating the order

After your application successfully updates the order, dispatch the
event.

For example, in a service:

``` php
use App\Events\OrderStatusChanged;
use App\Models\Order;

public function updateStatus(Order $order, string $newStatus): Order
{
    $order->update([
        'status' => $newStatus,
    ]);

    OrderStatusChanged::dispatch($order);

    return $order->fresh();
}
```

This is a simplified teaching example. Your real API must validate the
new status, authorize the user, and check that the status transition is
allowed before saving.

The important line is:

``` php
OrderStatusChanged::dispatch($order);
```

It tells Laravel that the event happened. The event class determines how
it is broadcast.

## Step 5 --- Authorize the private channel

Open `routes/channels.php`:

``` php
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('orders.{orderId}', function (User $user, int $orderId) {
    $order = Order::find($orderId);

    return $order && $user->can('view', $order);
});
```

This example assumes that your application has an `OrderPolicy` with a
`view` ability.

The policy should decide whether the authenticated user is allowed to
view that order. For example, it may allow the customer who owns the
order and the driver assigned to it.

**A channel name is not authorization.** A user must not gain access
just by guessing an order ID.

If your API uses bearer-token authentication, configure Echo's
private-channel authorization request to send the correct token. The
exact setup depends on your frontend and Laravel authentication
configuration.

## Step 6 --- Configure Echo in the frontend

If your project uses Laravel's Vite frontend setup, the broadcasting
installer may create `resources/js/echo.js`.

A typical Reverb Echo setup looks like this:

``` javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
    forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
    enabledTransports: ['ws', 'wss'],
});
```

Use the file generated by your installer as the starting point. Keep the
settings consistent with your installed Echo and Reverb versions.

If your frontend is a separate React application, install and configure
Echo in that frontend instead of assuming it shares Laravel's
`resources/js` directory.

### Listen for the event

``` javascript
const orderId = 25;

window.Echo.private(`orders.${orderId}`)
    .listen('.order.status', (event) => {
        console.log('Order ID:', event.id);
        console.log('New status:', event.status);

        document.getElementById('status').textContent = event.status;
    });
```

Example HTML:

``` html
<h2>My Order</h2>
<p>Status: <span id="status">Waiting...</span></p>
```

The leading dot in `.order.status` matters because we set a custom name
using `broadcastAs()`.

When the event arrives, Echo calls the callback and updates the page.

When the page no longer needs the subscription, leave the channel:

``` javascript
window.Echo.leave(`orders.${orderId}`);
```

In React, call this from the `useEffect` cleanup function so old
subscriptions do not remain after a component unmounts.

## Step 7 --- Run the processes

For local development, you normally need these processes running in
separate terminals.

**Terminal 1 --- Laravel application:**

``` bash
php artisan serve
```

**Terminal 2 --- Reverb server:**

``` bash
php artisan reverb:start --debug
```

**Terminal 3 --- Queue worker:**

``` bash
php artisan queue:work
```

**Terminal 4 --- Frontend assets, if using Vite:**

``` bash
npm run dev
```

The event implements `ShouldBroadcast`, so broadcasting is normally
queued. If the queue worker is not running, the broadcast job may wait
in the queue and the browser may receive nothing.

Make sure your queue connection is configured and required queue tables
have been migrated. Check existing migrations before generating
duplicate tables.

------------------------------------------------------------------------

# 5. Follow the complete message

``` text
1. Driver changes order status
          |
          v
2. Laravel API validates and authorizes the request
          |
          v
3. OrderService saves the new status in the database
          |
          v
4. OrderStatusChanged event is dispatched
          |
          v
5. Queue worker processes the broadcast job
          |
          v
6. Laravel sends the event to Reverb
          |
          v
7. Reverb delivers it to private-orders.25 subscribers
          |
          v
8. Laravel Echo receives the event in the browser
          |
          v
9. Customer screen displays the new status
```

The database remains the source of truth. WebSockets make the update
arrive faster.

------------------------------------------------------------------------

# 6. Three channel types

## Public channel

Anyone who knows the channel name can listen. There is no
private-channel authorization check.

``` php
use Illuminate\Broadcasting\Channel;

public function broadcastOn(): array
{
    return [
        new Channel('service-notices'),
    ];
}
```

Use this only for genuinely public information, such as a city-wide
service announcement.

## Private channel

A private channel requires authorization.

``` php
use Illuminate\Broadcasting\PrivateChannel;

new PrivateChannel("orders.{$this->order->id}");
```

Use it for customer orders, private messages, or other user-specific
information. **Default to private** whenever the information is not
public.

## Presence channel

A presence channel is protected and also tells clients who else is
currently connected.

``` php
use Illuminate\Broadcasting\PresenceChannel;

new PresenceChannel("restaurant.{$restaurantId}.kitchen");
```

Example authorization callback:

``` php
Broadcast::channel('restaurant.{id}.kitchen', function (User $user, int $id) {
    if (! $user->manages($id)) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
    ];
});
```

Frontend example:

``` javascript
window.Echo.join(`restaurant.${restaurantId}.kitchen`)
    .here((members) => {
        console.log('Already here:', members);
    })
    .joining((member) => {
        console.log('Joined:', member);
    })
    .leaving((member) => {
        console.log('Left:', member);
    });
```

Only return information that other channel members are allowed to see.
Do not expose email addresses, phone numbers, or secrets.

------------------------------------------------------------------------

# 7. What is a whisper?

A **whisper** is a temporary client-to-client signal sent through a
private or presence channel. It does not go through Laravel as a normal
application event.

A common example is a typing indicator:

``` javascript
window.Echo.private(`orders.${orderId}`)
    .whisper('typing', {
        name: 'Customer',
    });
```

Listen for it:

``` javascript
window.Echo.private(`orders.${orderId}`)
    .listenForWhisper('typing', (event) => {
        console.log(event.name, 'is typing...');
    });
```

Whispers are useful for temporary signals such as typing indicators or
cursor movement.

Do not use a whisper to change important database state. A client can
send untrusted data. For example, a driver whispering `delivered` must
not mark an order as delivered. The server must validate and authorize
that action through a normal API request.

------------------------------------------------------------------------

# 8. Broadcast event or notification?

  -----------------------------------------------------------------------
  Broadcast event                     Broadcast notification
  ----------------------------------- -----------------------------------
  Sent to a channel                   Addressed to a notifiable person

  Useful when several authorized      Useful when one user should receive
  viewers watch one resource          a notification

  Example: authorized viewers of      Example: the customer receives an
  order 25 see its status change      order update on their own
                                      notification channel
  -----------------------------------------------------------------------

A Laravel notification can use several channels:

``` php
public function via(object $notifiable): array
{
    return ['database', 'broadcast', 'mail'];
}
```

A notification can reach the user's database inbox, broadcast channel,
and email channel.

Use a broadcast event when the audience is defined by a channel, such as
a restaurant kitchen or everyone authorized to watch one order.

Use a notification when the message is addressed to a user and may also
need durable channels such as database or email.

------------------------------------------------------------------------

# 9. What happens when the connection drops?

A WebSocket connection can disconnect when:

-   A phone changes from Wi-Fi to mobile data.
-   The user enters a tunnel or lift.
-   The browser sleeps.
-   The server restarts.
-   The network becomes unavailable.

Echo can reconnect and resubscribe, but it cannot automatically replay
every event that happened while the client was disconnected.

## Correct recovery approach

When the client reconnects:

1.  Reconnect to the WebSocket server.
2.  Subscribe again to the required channel.
3.  Fetch the current order from the normal HTTP API.
4.  Replace the screen with the latest server state.
5.  Continue listening for new events.

Example fetch function:

``` javascript
async function refreshOrder(orderId) {
    const response = await fetch(`/api/v1/orders/${orderId}`);
    const order = await response.json();

    document.getElementById('status').textContent = order.status;
}
```

Call this when the page opens and after the WebSocket connection is
restored.

**Important rule: HTTP is the source of truth; the socket is an
accelerator.**

The API must still work when Reverb is stopped.

## Other failure cases

  -----------------------------------------------------------------------
  Problem                 What the user may see   Good design
  ----------------------- ----------------------- -----------------------
  Reverb is stopped       No live updates         Normal HTTP API still
                                                  works

  Queue worker is stopped Broadcast jobs wait     Monitor and run the
                                                  queue worker

  Network disconnects     Events may be missed    Refetch current state
                                                  after reconnect

  Event arrives twice     Duplicate UI update     Make event handlers
                                                  safe to repeat

  Events arrive out of    Old status may          Include a version or
  order                   overwrite new status    timestamp and ignore
                                                  stale events

  Many users connect      Server uses more memory Load-test concurrent
                          and connections         connections
  -----------------------------------------------------------------------

------------------------------------------------------------------------

# 10. Addis Eats broadcast map

Before implementing real-time features, decide what should be broadcast,
who should receive it, and whether the event must also be saved durably.

  --------------------------------------------------------------------------
  Event                Channel           Audience          Also durable?
  -------------------- ----------------- ----------------- -----------------
  `order.placed`       Restaurant        Authorized        Yes
                       kitchen presence  kitchen staff     
                       channel                             

  `order.status`       Private order     Customer and      Yes
                       channel           assigned driver   

  `driver.assigned`    Private order     Customer          Yes
                       channel                             

  `driver.location`    Private order     Customer while    Usually no
                       channel           delivery is       historical
                                         active            notification
                                                           needed

  `kitchen.presence`   Restaurant        Authorized        No; it represents
                       kitchen presence  managers/staff    current
                       channel                             connections

  `service.notice`     Public service    Connected users   Yes, if users
                       channel                             must see it later
  --------------------------------------------------------------------------

A customer who closes the app still needs to know that an order was
accepted or delivered. Those important updates need a durable channel
such as a database notification or an API endpoint.

A driver's old location is usually not useful as a notification after
the delivery has finished. Presence is temporary by nature.

------------------------------------------------------------------------

# 11. Security rules

1.  Use `wss://` in production so the connection is encrypted.
2.  Use private channels for private information.
3.  Authorize every private and presence channel.
4.  Reuse your existing policies instead of writing a different
    ownership rule in `channels.php`.
5.  Send only the fields the frontend needs using `broadcastWith()`.
6.  Never send passwords, tokens, secrets, or unnecessary personal data
    in event payloads.
7.  Do not trust whispers or other client-controlled messages.
8.  Remember that channel authorization happens when the client
    subscribes. Reauthorize when reconnecting.
9.  Do not make an API operation fail just because a broadcast server is
    unavailable.
10. Keep durable notifications for important events users must not miss.

------------------------------------------------------------------------

# 12. Practical exercise

Build the smallest possible live order tracker.

## What you should deliver

-   Reverb installed and running.
-   `BROADCAST_CONNECTION` configured.
-   An `OrderStatusChanged` event implementing `ShouldBroadcast`.
-   A private channel named `orders.{orderId}`.
-   A channel authorization callback that uses your order policy.
-   A small frontend page that subscribes and prints the new status.
-   `Echo.leave()` when the page is closed or the component is removed.

## Test with two browser windows

1.  Open the same order in Browser A.
2.  Open the same order in Browser B using a user authorized to view it.
3.  Change the order status through the API.
4.  Watch the new status appear in both browsers.
5.  Try subscribing as a user who is not allowed to view that order. The
    subscription should be refused.
6.  Stop Reverb and change the order status again. The API and database
    update should still work.
7.  Restart Reverb and reconnect. Fetch the order over HTTP to display
    its current status.

## Common mistakes

  -----------------------------------------------------------------------
  Mistake                             Why it causes trouble
  ----------------------------------- -----------------------------------
  Forgetting to run Reverb            There is no WebSocket server to
                                      deliver the event

  Forgetting the queue worker         Queued broadcast jobs are not
                                      processed

  Using a public channel for private  Anyone who knows the channel name
  orders                              may listen

  Forgetting the leading dot in       Echo may treat the name as a
  `.order.status`                     class-based event name

  Broadcasting the entire model       Private or unnecessary fields may
                                      leak

  Not calling `Echo.leave()`          Old subscriptions can remain after
                                      a component is removed

  Only listening for events, never    The client can be wrong after a
  fetching HTTP state                 disconnect

  Trusting a whisper to update an     Client messages are not trusted
  order                               server-side actions
  -----------------------------------------------------------------------

------------------------------------------------------------------------

# 13. Review questions

Try answering these without looking at the earlier sections.

1.  What is the difference between polling and WebSockets?
2.  What is Laravel Reverb responsible for?
3.  What does Laravel Echo do?
4.  Why should an order-status channel be private?
5.  What is the purpose of `ShouldBroadcast`?
6.  What is the purpose of `broadcastWith()`?
7.  What is the difference between a private channel and a presence
    channel?
8.  Why should a whisper never mark an order as delivered?
9.  What should the frontend do after reconnecting?
10. Why must the API continue working when Reverb is stopped?

## Short answers

1.  Polling repeatedly asks for changes; WebSockets keep a connection
    open so either side can send messages.
2.  Reverb runs the WebSocket server.
3.  Echo connects the frontend, subscribes to channels, and listens for
    events.
4.  An order is private and only authorized users should see its
    updates.
5.  It tells Laravel to broadcast the event.
6.  It controls which data is sent to the client.
7.  A private channel authorizes access; a presence channel also shares
    a safe list of connected members.
8.  A whisper is client-controlled and untrusted.
9.  Reconnect, resubscribe, and fetch the latest state from the HTTP
    API.
10. The database and API are the source of truth; live delivery must not
    be a single point of failure.

------------------------------------------------------------------------

# Final summary

Remember these five ideas:

1.  **Real-time** means updates arrive without repeatedly refreshing or
    polling.
2.  **WebSockets** keep a two-way connection open between client and
    server.
3.  **Reverb** is Laravel's WebSocket server; **Echo** is the frontend
    listener.
4.  **Private channels and authorization** protect information from
    unauthorized users.
5.  **HTTP remains the source of truth.** WebSockets make the experience
    faster, but important information must still be available after a
    disconnect.

## Learning resources

The uploaded Day 66 slide deck points to these resources:

-   Laravel Broadcasting: https://laravel.com/docs/11.x/broadcasting
-   Laravel Reverb: https://laravel.com/docs/11.x/reverb
-   Laravel Echo: https://github.com/laravel/echo
-   MDN WebSockets API:
    https://developer.mozilla.org/docs/Web/API/WebSockets_API
-   MDN Server-Sent Events:
    https://developer.mozilla.org/docs/Web/API/Server-sent_events
-   WebSocket Protocol (RFC 6455):
    https://www.rfc-editor.org/rfc/rfc6455

The slide deck lists Laravel 11 documentation links. Since your project
uses Laravel 13, use the documentation version matching your installed
Laravel packages when checking version-specific installation or
configuration details.
