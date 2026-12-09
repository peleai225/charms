<?php

namespace Tests\Feature;

use App\Events\OrderStatusUpdated;
use App\Listeners\SendPushOnOrderUpdate;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Application installable : manifeste, icônes, clés, abonnement et suivi de commande par notification.
 */
class PwaPushTest extends TestCase
{
    use RefreshDatabase;

    private array $subscription = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
        'keys' => ['p256dh' => 'BPublicKeyExample', 'auth' => 'AuthSecret'],
    ];

    private function customer(): Customer
    {
        return Customer::create(['first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'awa@example.com', 'phone' => '0700000000']);
    }

    private function order(string $status): Order
    {
        $address = ['first_name' => 'Awa', 'last_name' => 'Koné', 'address' => 'Lobia', 'city' => 'Daloa', 'postal_code' => '00225', 'country' => 'CI'];

        return Order::create(array_merge(
            ['order_number' => 'CMD-PUSH-1', 'customer_id' => $this->customer()->id, 'status' => $status, 'payment_status' => 'pending', 'payment_method' => 'cash_on_delivery',
                'subtotal' => 5000, 'total' => 5000, 'billing_email' => 'awa@example.com'],
            collect($address)->mapWithKeys(fn ($v, $k) => ["billing_{$k}" => $v, "shipping_{$k}" => $v])->all(),
        ));
    }

    public function test_manifest_uses_shop_name_and_generated_icons(): void
    {
        Setting::set('site_name', 'Librairie du Commerce');
        Setting::clearCache();

        $this->get('/manifest.json')
            ->assertOk()
            ->assertJsonPath('name', 'Librairie du Commerce')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.0.src', url('/pwa-icon/192'));
    }

    public function test_icons_are_square_png_at_requested_size(): void
    {
        $response = $this->get('/pwa-icon/192?maskable=1')->assertOk()->assertHeader('Content-Type', 'image/png');
        [$w, $h] = getimagesizefromstring($response->getContent());
        $this->assertSame([192, 192], [$w, $h]);

        $this->get('/pwa-icon/300')->assertNotFound();
    }

    public function test_vapid_keys_are_created_once_and_reused(): void
    {
        $first = $this->getJson('/push/cle')->assertOk()->json('key');
        $this->assertNotEmpty($first);

        Setting::clearCache();
        $this->assertSame($first, $this->getJson('/push/cle')->json('key'));
    }

    public function test_subscription_after_an_order_is_linked_to_its_customer_and_kept_on_anonymous_refresh(): void
    {
        $customer = $this->customer();

        $this->withSession(['push_customer_id' => $customer->id])
            ->postJson('/push/abonnement', $this->subscription)->assertOk();
        $this->assertSame($customer->id, PushSubscription::first()->customer_id);

        // Visite suivante sans session : le rattachement ne doit pas disparaître
        $this->flushSession();
        $this->postJson('/push/abonnement', $this->subscription)->assertOk();
        $this->assertSame($customer->id, PushSubscription::first()->customer_id);
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_shipping_an_order_notifies_its_customer(): void
    {
        $order = $this->order(Order::STATUS_SHIPPED);

        $push = Mockery::mock(PushNotificationService::class);
        $push->shouldReceive('sendToCustomer')->once()
            ->withArgs(fn ($id, $title, $body) => $id === $order->customer_id && $title === 'Commande expédiée' && str_contains($body, $order->order_number))
            ->andReturn(1);

        (new SendPushOnOrderUpdate($push))->handle(new OrderStatusUpdated($order, Order::STATUS_PROCESSING));
    }

    public function test_status_without_message_sends_nothing(): void
    {
        $order = $this->order(Order::STATUS_PROCESSING);
        $push = Mockery::mock(PushNotificationService::class);
        $push->shouldNotReceive('sendToCustomer');

        (new SendPushOnOrderUpdate($push))->handle(new OrderStatusUpdated($order, Order::STATUS_CONFIRMED));
    }

    public function test_admin_broadcast_requires_an_internal_link(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.push.send'), ['title' => 'Rentrée', 'body' => 'Les listes sont en ligne', 'url' => 'https://ailleurs.com'])
            ->assertSessionHasErrors('url');
    }
}
