# Laravel WebSockets and Real-Time Communication

## Beginner-Friendly Practical Guide

**Source lesson:** CodeOps Module 4 --- Day 66: WebSockets & Real-Time
(Laravel)\
**Practical examples:** A simple live message feed and Addis Eats order
tracking.

------------------------------------------------------------------------

## 1. Learning objectives

By the end of this lesson, you should be able to:

1.  Explain polling, long polling, Server-Sent Events (SSE), and
    WebSockets.
2.  Explain Laravel broadcasting and broadcast events.
3.  Install and run Laravel Reverb.
4.  Subscribe to events using Laravel Echo.
5.  Distinguish public, private, and presence channels.
6.  Design real-time features that remain reliable when connections
    fail.

## 2. What is real-time communication?

Imagine a customer orders food. The restaurant accepts the order, a
driver picks it up, and the order is delivered. Without real-time
communication, the customer may need to refresh the page to see each
status change.

With real-time communication, the server sends an update to the
customer's open application. The customer sees the new status without
refreshing.

Examples include chat, live order tracking, typing indicators, online
user lists, live dashboards, and driver location updates.

Real-time is not automatically necessary for every feature. Use it when
immediate updates justify the additional infrastructure.

## 3. Four communication approaches

### 3.1 Polling

The browser repeatedly asks the server whether anything has changed.

``` javascript
setInterval(async () => {
    const response = await fetch('/api/orders/24550');
    const order = await response.json();

    console.log(order.status);
}, 5000);
```

This sends a request every five seconds.

**Advantages:** easy to implement, uses ordinary HTTP, and requires no
WebSocket server.

**Disadvantages:** many requests may return unchanged data; updates may
be delayed until the next request; repeated requests consume bandwidth,
battery, and server capacity.

Use polling when data changes infrequently and a small delay is
acceptable.

### 3.2 Long polling

The browser sends a request and the server keeps it open until new data
is available or a timeout occurs. The browser then sends another
request. It can provide faster updates than ordinary polling, but
requires careful timeout and request handling.

### 3.3 Server-Sent Events (SSE)

SSE keeps an HTTP connection open so the server can send text-based
events to the browser.

**Direction: Server → Browser**

SSE is useful for feeds and status updates when the browser does not
need to send real-time messages back through the same connection.

### 3.4 WebSockets

WebSockets create a persistent connection that allows both sides to send
messages.

**Direction: Browser ↔ Server**

They are useful for chat, presence, typing indicators, and live
location.

### 3.5 Comparison

  --------------------------------------------------------------------------------------
  Feature        Polling         Long polling       SSE            WebSockets
  -------------- --------------- ------------------ -------------- ---------------------
  Direction      Client asks     Client asks;       Server to      Both directions
                                 server waits       client         

  Connection     New request     Held until         Held open      Held open
                 each time       response/timeout                  

  Latency        Up to polling   Near instant       Near instant   Near instant
                 interval                                          

  Reconnection   Polling loop    Client repeats     Built-in       Client
                                 request            browser        library/application
                                                    support        handles it

  Complexity     Low             Low--medium        Low            Higher

  Typical use    Slow-changing   Legacy fallback    One-way live   Chat, presence,
                 data                               feed           tracking
  --------------------------------------------------------------------------------------

**Decision rule:** Start with ordinary HTTP or polling. Consider SSE for
one-way updates. Choose WebSockets when you need two-way communication
or features such as presence and live location. Do not choose WebSockets
just because they look modern.

## 4. What happens when a WebSocket connects?

A WebSocket connection begins with an HTTP upgrade request. The server
accepts the upgrade with:

``` http
HTTP/1.1 101 Switching Protocols
```

After that, the connection is no longer an ordinary request-response
exchange. Both sides can send WebSocket frames until the connection
closes.

-   `ws://` is the unencrypted WebSocket scheme.
-   `wss://` is the encrypted scheme and should be used in production.

The connection is stateful and can disconnect when a phone changes
networks, a laptop sleeps, or the network becomes unavailable. Your
application must handle reconnects and missed updates.

## 5. Laravel broadcasting: the basic idea

Laravel broadcasting sends server-side events to connected clients.

The main pieces are:

1.  **Laravel event:** Represents something that happened in your
    application.
2.  **Broadcast interface:** Marks the event for broadcasting.
3.  **Channel:** Defines the audience for the event.
4.  **Reverb:** The WebSocket server.
5.  **Echo:** The JavaScript client library that subscribes to channels
    and listens for events.

``` text
User action
    |
    v
Laravel application
    |
    v
Broadcast event
    |
    v
Laravel Reverb
    |
    v
Laravel Echo in the browser
    |
    v
Update the page
```

## 6. Build a simple Laravel real-time example

We will create a small message feed. When a Laravel route dispatches a
message event, any browser subscribed to the `messages` channel receives
it.

> This is a learning demonstration. A public channel keeps the first
> example simple. Do not send private user or business data through a
> public channel.

### Step 1 --- Prepare Laravel

Open your Laravel project directory and check the version:

``` bash
php artisan --version
```

### Step 2 --- Install broadcasting

``` bash
php artisan install:broadcasting
```

This command configures broadcasting and may install or update the files
and JavaScript dependencies required by your Laravel version. Review the
generated files instead of blindly replacing them.

If JavaScript dependencies have not been installed:

``` bash
npm install
```

### Step 3 --- Configure Reverb

The installer may generate environment values. Configure the
broadcasting connection and Reverb settings in `.env`, using the
generated credentials consistently.

``` dotenv
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=local-app
REVERB_APP_KEY=local-key
REVERB_APP_SECRET=local-secret

REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

For local development, HTTP/WebSocket settings are normal. Production
must use HTTPS/WSS and a properly configured reverse proxy.

After changing environment configuration, clear cached configuration if
necessary:

``` bash
php artisan config:clear
```

### Step 4 --- Start Reverb

``` bash
php artisan reverb:start --debug
```

Keep this terminal open. Reverb is a long-running process, not a
one-time Artisan command. The debug option helps you observe connections
and messages.

### Step 5 --- Create a broadcast event

``` bash
php artisan make:event MessageSent
```

Open `app/Events/MessageSent.php`:

``` php
<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $message
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('messages'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return [
            'message' => $this->message,
        ];
    }
}
```

Important methods:

-   `broadcastOn()` chooses the channel.
-   `broadcastAs()` defines the event name heard by the client.
-   `broadcastWith()` explicitly controls the data sent over the
    connection.

`ShouldBroadcast` queues the broadcast. A queue worker must be running:

``` bash
php artisan queue:work
```

The source lesson also describes `ShouldBroadcastNow`, which sends
inline rather than through the queue. It is generally not the preferred
production choice.

### Step 6 --- Dispatch the event

For a quick local demonstration, add this route to `routes/web.php`:

``` php
use App\Events\MessageSent;
use Illuminate\Support\Facades\Route;

Route::get('/send-message', function () {
    MessageSent::dispatch('Hello! This is my first real-time message.');

    return response()->json([
        'success' => true,
        'message' => 'Broadcast event dispatched.',
    ]);
});
```

Visit `/send-message` to dispatch the event.

This GET route is only for a local lesson. In a real application,
state-changing actions should use an appropriate authenticated and
authorized POST/PATCH endpoint, with validation and CSRF protection
where applicable.

### Step 7 --- Configure Laravel Echo

The installer may already have generated Echo configuration. Inspect
`resources/js/echo.js` and your JavaScript entry point before adding
duplicate setup.

A typical Reverb Echo configuration looks like this:

``` javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 8080),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 8080),
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
});
```

Make sure this file is imported by your application's JavaScript entry
point. The installer may already have done this:

``` javascript
import './echo';
```

Do not create a second Echo instance if one is already configured.

### Step 8 --- Listen for the event

In JavaScript that runs after Echo is initialized:

``` javascript
window.Echo.channel('messages')
    .listen('.message.sent', (event) => {
        console.log('New message:', event.message);
        alert(event.message);
    });
```

**Important:** The event name begins with a dot: `.message.sent`. This
tells Echo to listen for the custom name returned by `broadcastAs()`.

In Vue, React, or Inertia components, place subscriptions in the
appropriate component lifecycle and leave the channel when the component
is destroyed or unmounted. Avoid duplicate subscriptions on repeated
renders.

### Step 9 --- Run the application

Use separate terminals:

**Terminal 1 --- Reverb**

``` bash
php artisan reverb:start --debug
```

**Terminal 2 --- Laravel**

``` bash
php artisan serve
```

**Terminal 3 --- Queue worker**

``` bash
php artisan queue:work
```

**Terminal 4 --- Vite**

``` bash
npm run dev
```

Open the application in two browser tabs. Ensure both tabs have loaded
the JavaScript that subscribes to `messages`. Then visit:

``` text
http://127.0.0.1:8000/send-message
```

The subscribed tabs should receive the message without refreshing.

If no event arrives, check that:

-   Reverb is running.
-   The queue worker is running because the event implements
    `ShouldBroadcast`.
-   The browser loaded the Echo configuration.
-   Laravel and the browser use the same Reverb host, port, key, and
    scheme.
-   Both sides use the exact same channel and event names.
-   The listener includes the leading dot for the custom event name.
-   The browser console and Reverb debug terminal show no connection
    errors.

## 7. The three channel types

### 7.1 Public channel

Anyone who knows the channel name can subscribe. No channel
authorization callback is required.

``` php
use Illuminate\Broadcasting\Channel;

public function broadcastOn(): array
{
    return [
        new Channel('service-notices'),
    ];
}
```

Use public channels only for genuinely public information, such as a
city-wide service notice.

### 7.2 Private channel

A private channel requires Laravel to authorize the user before allowing
a subscription.

``` php
use Illuminate\Broadcasting\PrivateChannel;

public function broadcastOn(): array
{
    return [
        new PrivateChannel("orders.{$this->order->id}"),
    ];
}
```

Add authorization to `routes/channels.php`:

``` php
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('orders.{orderId}', function (User $user, int $orderId) {
    $order = Order::find($orderId);

    return $order && $user->can('view', $order);
});
```

This example reuses an existing policy instead of creating a second,
potentially inconsistent ownership rule.

### 7.3 Presence channel

A presence channel is an authorized channel that also tells clients
which authorized members are connected.

``` php
use Illuminate\Broadcasting\PresenceChannel;

public function broadcastOn(): array
{
    return [
        new PresenceChannel("restaurant.{$this->restaurantId}.kitchen"),
    ];
}
```

Example authorization:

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

Only return information that other members are allowed to see. Presence
data is visible to members of that channel.

**Security rule: Default to private.** A public channel such as
`orders.24550` can expose one customer's order to another person who
guesses the channel name. This is a broken object-level authorization
risk.

## 8. Why `broadcastWith()` matters

Avoid broadcasting an entire Eloquent model when the client needs only a
few fields. A model may contain personal or internal information such as
a phone number, address, internal IDs, or financial fields.

Prefer a deliberate payload:

``` php
public function broadcastWith(): array
{
    return [
        'id' => $this->order->id,
        'status' => $this->order->status->value,
        'label' => $this->order->status->label(),
        'eta' => $this->order->eta?->toIso8601String(),
    ];
}
```

A carefully shaped payload is smaller, more stable, and safer.

## 9. Events versus notifications

Use a **notification** when a message is addressed to a particular user
and may also be delivered through database, mail, or other notification
channels.

Use an **event** when something happened and multiple subscribers to a
shared channel need to know about it.

A Laravel notification can include broadcasting:

``` php
public function via(object $notifiable): array
{
    return ['database', 'broadcast', 'mail'];
}
```

Control its broadcast payload with `toBroadcast()`:

``` php
use Illuminate\Notifications\Messages\BroadcastMessage;

public function toBroadcast(object $notifiable): BroadcastMessage
{
    return new BroadcastMessage([
        'order_id' => $this->order->id,
        'status' => $this->order->status->value,
        'label' => $this->order->status->label(),
    ]);
}
```

Laravel delivers broadcast notifications to the notifiable user's
private notification channel.

For an order status change, an application may use both: - A broadcast
notification for the customer. - A broadcast event for the restaurant
kitchen or another shared audience.

## 10. Presence and whispers

### Presence events

Echo provides methods to track members:

``` javascript
Echo.join(`restaurant.${restaurantId}.kitchen`)
    .here((members) => {
        console.log('Already connected:', members);
    })
    .joining((member) => {
        console.log('Joined:', member);
    })
    .leaving((member) => {
        console.log('Left:', member);
    });
```

Presence helps answer questions such as which kitchen staff are
connected, which drivers are online, and how many support agents are
available. Presence is temporary; it reflects live connections, not a
durable database record.

### Whispers

Whispers are client-to-client ephemeral messages sent through a private
or presence channel.

``` javascript
Echo.private(`orders.${orderId}`)
    .whisper('typing', {
        name: currentUser.name,
    });
```

Listen for one:

``` javascript
Echo.private(`orders.${orderId}`)
    .listenForWhisper('typing', (event) => {
        console.log(`${event.name} is typing`);
    });
```

Whispers do not go through your Laravel application as normal
server-side events. Treat them as untrusted client data. They are
appropriate for temporary signals such as typing indicators, not
business actions.

**Never accept a whisper as proof that an order was delivered or paid.**
Important state changes must be validated and processed by the server.

## 11. Addis Eats broadcast map

  ---------------------------------------------------------------------------------------------
  Event                Channel                     Type           Audience       Also durable?
  -------------------- --------------------------- -------------- -------------- --------------
  `order.placed`       `restaurant.{id}.kitchen`   Presence       Kitchen staff  Yes --- in-app
                                                                  on shift       and SMS

  `order.status`       `orders.{id}`               Private        Customer and   Yes --- in-app
                                                                  driver         and mail

  `driver.assigned`    `orders.{id}`               Private        Customer       Yes --- in-app

  `driver.location`    `orders.{id}`               Private        Customer while No --- old
                                                                  in transit     location is
                                                                                 not useful
                                                                                 later

  `kitchen.presence`   `restaurant.{id}.kitchen`   Presence       Managers       No --- live by
                                                                                 nature

  `service.notice`     `service-notices`           Public         Everyone       Yes --- in-app
                                                                  connected      
  ---------------------------------------------------------------------------------------------

Ask: **Does the user still need this information if the application was
closed when the event happened?**

If yes, provide a durable channel such as a database notification, mail,
or SMS. A WebSocket message is not a durable inbox.

## 12. Order tracking end to end

A robust order status update follows this sequence:

1.  The driver sends an authenticated and authorized HTTP request, such
    as `PATCH /orders/24550/status`.
2.  Laravel validates the request and checks the driver's permission.
3.  The application service validates the order transition and updates
    the database.
4.  Laravel dispatches the required notification and broadcast event.
5.  A queue worker processes the queued broadcast.
6.  Reverb sends the event to subscribed clients.
7.  Laravel Echo receives the event and the page updates.
8.  If the customer was offline, they later fetch the current order
    state over HTTP and can read the durable notification.

The database remains the source of truth. The WebSocket makes updates
faster; it does not guarantee that an offline user receives every
message.

## 13. Reconnect and failure handling

  -----------------------------------------------------------------------
  Failure                 User experience         Required design
  ----------------------- ----------------------- -----------------------
  Reverb is stopped       No live updates; HTTP   API must not depend on
                          features still work     successful broadcasting

  Queue worker is stopped Queued broadcasts are   Monitor queue health
                          delayed or absent       and depth

  Connection drops        Events may be missed    Fetch current state
                                                  after reconnect

  Duplicate event arrives Same update may be      Make handlers
                          processed twice         idempotent

  Events arrive out of    Old status may          Include
  order                   overwrite new status    timestamp/version and
                                                  ignore stale events

  Many users connect      Many held connections   Load-test concurrent
                          consume resources       connections
  -----------------------------------------------------------------------

### Refetch state after reconnect

Echo can reconnect and resubscribe, but it cannot replay every event
that happened while the client was disconnected.

After reconnect, fetch the latest resource state through HTTP:

``` javascript
Echo.connector.pusher.connection.bind('connected', () => {
    fetch(`/api/v1/orders/${orderId}`)
        .then((response) => response.json())
        .then((order) => {
            refreshState(order);
        });
});
```

Adapt the response handling to your API's actual response format.

**Design rule:** HTTP is the source of truth; the socket is an
accelerator.

Test this deliberately: stop Reverb, use the application, and confirm
ordinary business operations still work. The only thing that should be
lost is immediacy.

## 14. Production operations checklist

Reverb is a long-running service and must be operated like one.

-   [ ] Run Reverb under a process supervisor so it restarts if it
    exits.
-   [ ] Configure Nginx or another reverse proxy to forward WebSocket
    upgrade requests.
-   [ ] Use `wss://` in production.
-   [ ] Open and protect the required network port.
-   [ ] Monitor whether Reverb is running.
-   [ ] Monitor active connection count and message rate.
-   [ ] Size infrastructure for concurrent connections, not only HTTP
    requests per second.
-   [ ] Use Redis as a backplane when scaling across multiple Reverb
    nodes, as required by the deployment design.
-   [ ] Authorize every private and presence channel.
-   [ ] Reuse existing policies in `routes/channels.php`.
-   [ ] Keep broadcast payloads minimal and free of secrets or
    unnecessary personal data.
-   [ ] Keep durable delivery for information users must receive while
    offline.
-   [ ] Refetch state after reconnect.
-   [ ] Prove the application still works when Reverb is stopped.

## 15. Common mistakes

1.  **Using a public channel for private information.** Use a private
    channel and authorize it.
2.  **Broadcasting an entire model.** Define `broadcastWith()` and
    expose only necessary fields.
3.  **Forgetting the queue worker.** `ShouldBroadcast` queues the
    broadcast; the worker must process it.
4.  **Forgetting the custom event's leading dot.** If `broadcastAs()`
    returns `message.sent`, listen with `.message.sent`.
5.  **Creating repeated subscriptions.** Clean up subscriptions when
    components unmount.
6.  **Assuming reconnect replays missed events.** It does not; refetch
    current state over HTTP.
7.  **Treating whispers as trusted commands.** They are
    client-controlled ephemeral signals.
8.  **Making the API depend on Reverb.** Broadcasting failure must not
    break the core business operation.
9.  **Using WebSockets for everything.** Choose the simplest transport
    that meets the requirement.

## 16. Practical exercises

### Exercise 1 --- First message

-   [ ] Install broadcasting.
-   [ ] Start Reverb.
-   [ ] Create `MessageSent`.
-   [ ] Dispatch the event from a local route.
-   [ ] Subscribe with Echo.
-   [ ] Open two browser tabs and confirm both receive the message.

### Exercise 2 --- Private order channel

Create an `OrderStatusChanged` event implementing `ShouldBroadcast`.

Requirements: - Use a private channel named `orders.{orderId}`. - Use
`broadcastAs()` to define `order.status`. - Use `broadcastWith()` to
send only order ID, status, label, and ETA. - Authorize the channel in
`routes/channels.php`. - Reuse the existing `OrderPolicy` view
permission.

### Exercise 3 --- Presence channel

Create a presence channel for one restaurant kitchen.

Requirements: - Only staff authorized to manage the restaurant may
subscribe. - Return only the staff member's ID and display name. -
Display current members with Echo's `here`, `joining`, and `leaving`
callbacks.

### Exercise 4 --- Test two clients

-   Subscribe two browsers or browser profiles to the same authorized
    order.
-   Change the order status through the normal HTTP endpoint.
-   Confirm both authorized clients receive the update.
-   Try subscribing as a user who does not own or manage the order;
    access must be refused.

### Exercise 5 --- Test failure behavior

-   Stop Reverb.
-   Continue using normal order APIs.
-   Confirm the order can still be updated and read.
-   Restart Reverb.
-   Reconnect the browser and fetch the current order state.
-   Confirm the screen is correct even if it missed events while
    offline.

## 17. Review questions

1.  Give one situation where polling is appropriate, one where SSE is
    appropriate, and one that genuinely needs WebSockets.
2.  What does the HTTP `101 Switching Protocols` response indicate?
3.  Why should `broadcastWith()` almost always be implemented?
4.  What vulnerability can occur when an order-specific channel is
    public?
5.  A customer loses network access while an order is delivered. What
    must the client do after reconnecting?
6.  Which events in the Addis Eats broadcast map also need durable
    delivery? Why?
7.  What is the difference between a private channel and a presence
    channel?
8.  Why should a whisper never be used to mark an order as delivered?
9.  Why must the application continue working when Reverb is stopped?

## 18. Key takeaways

-   Polling, long polling, SSE, and WebSockets solve different
    communication problems.
-   WebSockets provide two-way communication over a persistent
    connection.
-   Laravel events describe what happened; broadcasting sends selected
    events to subscribed clients.
-   Reverb is the WebSocket server; Echo is the browser-side client.
-   Public, private, and presence channels have different authorization
    and membership behavior.
-   `broadcastWith()` controls the payload and helps prevent data
    leakage.
-   `ShouldBroadcast` queues broadcasts, so queue workers matter.
-   Presence and whispers are useful for temporary real-time behavior,
    not durable business state.
-   HTTP remains the source of truth.
-   Reconnect by refetching current state; do not assume missed events
    will be replayed.
-   A production real-time feature must be secure, observable,
    recoverable, and optional to the core HTTP workflow.

## 19. Learning resources

The source lesson recommends:

1.  Laravel 11 --- Broadcasting:
    https://laravel.com/docs/11.x/broadcasting
2.  Laravel Reverb: https://laravel.com/docs/11.x/reverb
3.  MDN --- WebSockets API:
    https://developer.mozilla.org/docs/Web/API/WebSockets_API
4.  MDN --- Server-sent events:
    https://developer.mozilla.org/docs/Web/API/Server-sent_events
5.  Laravel Echo: https://github.com/laravel/echo
6.  RFC 6455 --- The WebSocket Protocol:
    https://www.rfc-editor.org/rfc/rfc6455

> The source slides refer to Laravel 11 documentation. When implementing
> in a newer Laravel release, check the documentation for the exact
> version installed in your project and inspect the files generated by
> `install:broadcasting`.
