<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        // Vitrine, admin et super-admin n'ont pas le même gabarit Blade (la barre
        // latérale admin est dans layouts.admin). Une version différente par
        // « coque » force Inertia à recharger la page en passant de l'une à l'autre.
        $shell = match ($request->segment(1)) {
            'admin' => 'admin',
            'superadmin' => 'superadmin',
            default => 'front',
        };

        return parent::version($request).'-'.$shell;
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Auth user data
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role ?? 'customer',
                ] : null,
            ],

            // Flash messages
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
            ],

            // Validation errors
            'errors' => fn () => $request->session()->get('errors')
                ? $request->session()->get('errors')->getBag('default')->getMessages()
                : (object) [],

            // Site settings (cached)
            'settings' => fn () => cache()->remember('site_settings', 300, function () {
                return [
                    'site_name' => \App\Models\Setting::get('site_name', config('app.name', 'Chamse')),
                    'site_description' => \App\Models\Setting::get('site_description'),
                    'logo' => \App\Models\Setting::get('logo'),
                    'favicon' => \App\Models\Setting::get('favicon'),
                    // Mêmes valeurs que les variables CSS du thème (ThemeColors)
                    'primary_color' => \App\Support\ThemeColors::hex(\App\Models\Setting::get('primary_color'), \App\Support\ThemeColors::DEFAULTS['primary']),
                    'secondary_color' => \App\Support\ThemeColors::hex(\App\Models\Setting::get('secondary_color'), \App\Support\ThemeColors::DEFAULTS['secondary']),
                    'accent_color' => \App\Support\ThemeColors::hex(\App\Models\Setting::get('accent_color'), \App\Support\ThemeColors::DEFAULTS['accent']),
                    'theme_mode' => \App\Models\Setting::get('theme_mode', 'light'),
                    'footer_text' => \App\Models\Setting::get('footer_text'),
                    'contact_phone' => \App\Models\Setting::get('contact_phone'),
                    'contact_email' => \App\Models\Setting::get('contact_email'),
                    'contact_address' => \App\Models\Setting::get('contact_address'),
                    'currency_symbol' => \App\Models\Setting::get('currency_symbol', 'F CFA'),
                    'social_whatsapp' => \App\Models\Setting::get('social_whatsapp'),
                    'social_facebook' => \App\Models\Setting::get('social_facebook'),
                    'social_instagram' => \App\Models\Setting::get('social_instagram'),
                    'whatsapp_order_enabled' => \App\Models\Setting::get('whatsapp_order_enabled', '1'),
                    // Mode librairie : champs ISBN / auteur / éditeur dans l'admin
                    'book_mode' => \App\Models\Setting::get('book_mode', '0') === '1',
                    // Bandeau cookies : utile seulement si un traceur est configuré
                    'has_trackers' => (bool) (\App\Models\Setting::get('ga4_id') || \App\Models\Setting::get('meta_pixel_id') || \App\Models\Setting::get('tiktok_pixel_id')),
                    'image_search_enabled' => (bool) \App\Models\Setting::get('ai_api_key')
                        && \App\Models\Setting::get('ai_image_search_enabled', '1') === '1',
                ];
            }),

            // Top categories for nav dropdown
            'nav_categories' => fn () => cache()->remember('nav_categories', 1800, function () {
                return \App\Models\Category::active()
                    ->roots()
                    ->with('children.children')
                    ->ordered()
                    ->take(10)
                    ->get()
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'slug' => $c->slug,
                        'image' => $c->image,
                        'children' => $c->children->map(fn ($ch) => [
                            'id' => $ch->id,
                            'name' => $ch->name,
                            'slug' => $ch->slug,
                            'children' => $ch->children->map(fn ($gc) => [
                                'id' => $gc->id,
                                'name' => $gc->name,
                                'slug' => $gc->slug,
                            ])->values()->toArray(),
                        ])->values()->toArray(),
                    ])
                    ->toArray();
            }),

            // Cart count (depuis la table carts en DB)
            'cart_count' => fn () => \App\Models\Cart::where('session_id', session()->getId())
                ->withSum('items', 'quantity')
                ->first()
                ?->items_sum_quantity ?? 0,

            // Heure du serveur : les comptes à rebours ne dépendent pas de l'horloge du téléphone
            'server_now' => fn () => now()->toIso8601String(),

            // Bannières globales (announcement_bar + popup_center) — toutes les pages
            'banners' => fn () => cache()->remember('banners_global', 120, function () {
                $fmt = fn ($b) => [
                    'id' => $b->id,
                    'title' => $b->title,
                    'subtitle' => $b->subtitle,
                    'description' => $b->description,
                    'link' => $b->link,
                    'button_text' => $b->button_text,
                    'image_url' => $b->image_url,
                    'background_color' => $b->background_color,
                    'text_color' => $b->text_color,
                    'ends_at' => $b->ends_at?->toIso8601String(),
                    'show_countdown' => (bool) $b->show_countdown,
                ];

                return [
                    'announcement' => \App\Models\Banner::active()
                        ->position('announcement_bar')
                        ->orderBy('order')
                        ->get()
                        ->map($fmt)
                        ->values()
                        ->all(),
                    'popup' => ($p = \App\Models\Banner::active()->position('popup_center')->orderBy('order')->first())
                        ? $fmt($p)
                        : null,
                ];
            }),
        ]);
    }
}
