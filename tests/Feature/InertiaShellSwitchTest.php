<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * La vitrine et l'admin n'ont pas le même gabarit Blade (la barre latérale admin
 * est dans layouts.admin). Une navigation Inertia de l'un vers l'autre doit donc
 * forcer un rechargement complet, sinon l'admin s'affiche sans sa barre latérale.
 */
class InertiaShellSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_inertia_visit_from_storefront_to_admin_forces_a_full_page_load(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $frontVersion = app(HandleInertiaRequests::class)->version(Request::create('/connexion'));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $frontVersion])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');
    }

    public function test_inertia_visit_inside_admin_stays_a_partial_load(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $adminVersion = app(HandleInertiaRequests::class)->version(Request::create('/admin/products'));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $adminVersion])
            ->assertOk()
            ->assertHeader('X-Inertia', 'true');
    }
}
