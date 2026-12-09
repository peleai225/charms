<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cookies : Google Analytics, Meta et TikTok ne se chargent qu'après l'accord du visiteur.
 */
class CookieConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_trackers_are_not_loaded_before_consent(): void
    {
        Setting::set('ga4_id', 'G-TEST123');
        Setting::set('meta_pixel_id', '123456789');
        Setting::clearCache();

        $this->get('/')
            ->assertOk()
            // Plus de balise <script src=…> ni de pixel <noscript> chargés d'office
            ->assertDontSee('<script async src="https://www.googletagmanager.com', false)
            ->assertDontSee('facebook.com/tr?id=', false)
            // Chargement différé, piloté par le cookie de consentement
            ->assertSee('window.__trackers', false)
            ->assertSee('cookie_consent', false)
            ->assertInertia(fn ($page) => $page->where('settings.has_trackers', true));
    }

    public function test_banner_is_not_needed_without_trackers(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->where('settings.has_trackers', false));
    }
}
