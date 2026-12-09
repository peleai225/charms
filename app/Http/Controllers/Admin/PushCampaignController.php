<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Envoi d'une notification à tous les appareils abonnés (nouveautés, listes scolaires, promotions).
 */
class PushCampaignController extends Controller
{
    public function index()
    {
        Inertia::setRootView('layouts.admin-inertia');

        return Inertia::render('Admin/Push/Index', [
            'subscribers' => PushSubscription::count(),
            'customers' => PushSubscription::whereNotNull('customer_id')->distinct('customer_id')->count('customer_id'),
        ]);
    }

    public function send(Request $request, PushNotificationService $push)
    {
        $data = $request->validate([
            'title' => 'required|string|max:60',
            'body' => 'required|string|max:160',
            'url' => ['nullable', 'string', 'max:255', 'regex:#^/[^/]#'],
        ], [
            'url.regex' => 'Indiquez une page de la boutique, par exemple /listes-scolaires.',
        ]);

        $sent = $push->sendToAll($data['title'], $data['body'], $data['url'] ?: '/');

        return back()->with($sent > 0 ? 'success' : 'error', $sent > 0
            ? "Notification envoyée sur {$sent} appareil(s)."
            : "Aucun appareil n'a reçu la notification.");
    }
}
