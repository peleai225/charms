<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Events\OrderCreated;
use App\Events\OrderPaid;
use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Services\PushNotificationService;
use Illuminate\Support\Facades\Log;

/**
 * Suivi de commande par notification sur le téléphone du client (s'il a accepté).
 */
class SendPushOnOrderUpdate
{
    /** Statut => [titre, message] ; {n} = numéro de commande */
    private const STATUS_MESSAGES = [
        Order::STATUS_CONFIRMED => ['Commande confirmée', 'Votre commande {n} est confirmée, nous la préparons.'],
        Order::STATUS_SHIPPED => ['Commande expédiée', 'Votre commande {n} est en route.'],
        Order::STATUS_DELIVERY_IN_PROGRESS => ['Livraison en cours', 'Le livreur arrive avec votre commande {n}.'],
        Order::STATUS_DELIVERED => ['Commande livrée', 'Votre commande {n} a été livrée. Merci pour votre confiance !'],
    ];

    public function __construct(protected PushNotificationService $pushService) {}

    public function handle(object $event): void
    {
        $order = $event->order;
        if (! $order->customer_id) {
            return;
        }

        [$title, $body] = match (true) {
            $event instanceof OrderCreated => ['Commande reçue', 'Votre commande {n} est bien enregistrée.'],
            $event instanceof OrderPaid => ['Paiement confirmé', 'Le paiement de votre commande {n} est confirmé.'],
            $event instanceof OrderCancelled => ['Commande annulée', 'Votre commande {n} a été annulée.'],
            $event instanceof OrderStatusUpdated => self::STATUS_MESSAGES[$order->status] ?? [null, null],
            default => [null, null],
        };

        if (! $title) {
            return;
        }

        try {
            $this->pushService->sendToCustomer($order->customer_id, $title, str_replace('{n}', $order->order_number, $body), $this->orderUrl($order));
        } catch (\Throwable $e) {
            Log::error('Notification de commande non envoyée : '.$e->getMessage());
        }
    }

    /** Client avec compte : sa commande ; client invité : la page de suivi. */
    private function orderUrl(Order $order): string
    {
        return $order->customer?->user_id
            ? route('account.orders.show', $order->order_number)
            : route('order-tracking.index');
    }
}
