<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Support\PushKeys;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class PushNotificationService
{
    public function sendToCustomer(int $customerId, string $title, string $body, string $url = '/'): int
    {
        return $this->sendToSubscriptions(PushSubscription::where('customer_id', $customerId)->get(), $title, $body, $url);
    }

    /** Envoi à tous les abonnés ; renvoie le nombre de notifications remises. */
    public function sendToAll(string $title, string $body, string $url = '/'): int
    {
        $sent = 0;
        PushSubscription::query()->chunkById(200, function ($subs) use (&$sent, $title, $body, $url) {
            $sent += $this->sendToSubscriptions($subs, $title, $body, $url);
        });

        return $sent;
    }

    protected function sendToSubscriptions($subscriptions, string $title, string $body, string $url): int
    {
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $keys = PushKeys::get();
        if (! $keys || ! class_exists(WebPush::class)) {
            Log::warning('Notifications push : clés VAPID ou bibliothèque web-push absentes');

            return 0;
        }

        $sent = 0;

        try {
            $webPush = new WebPush(['VAPID' => [
                'subject' => config('app.url'),
                'publicKey' => $keys['publicKey'],
                'privateKey' => $keys['privateKey'],
            ]]);

            $payload = json_encode([
                'title' => $title,
                'body' => $body,
                'url' => $url,
                'icon' => url('/pwa-icon/192'),
                'badge' => url('/pwa-icon/96'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            foreach ($subscriptions as $sub) {
                $webPush->queueNotification(Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'publicKey' => $sub->public_key,
                    'authToken' => $sub->auth_token,
                ]), $payload);
            }

            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $sent++;
                } elseif ($report->isSubscriptionExpired()) {
                    // Appareil désinstallé ou permission retirée : l'abonnement ne servira plus
                    PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                } else {
                    Log::warning('Notification push non remise', ['reason' => $report->getReason()]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Notifications push : '.$e->getMessage());
        }

        return $sent;
    }
}
