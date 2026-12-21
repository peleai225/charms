<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * La page /connexion est une page Inertia (vitrine). Si on y renvoie un admin
 * par une redirection classique, Inertia l'affiche dans la coque de la vitrine :
 * le tableau de bord apparaît sans la barre latérale de l'admin.
 * Il faut forcer un vrai chargement de page (réponse 409 + X-Inertia-Location).
 */
class AdminLoginFromShopTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::factory()->create([
            'role'      => $role,
            'is_active' => true,
            'password'  => Hash::make('secret123'),
        ]);
    }

    private function inertiaHeaders(): array
    {
        $version = (new \App\Http\Middleware\HandleInertiaRequests)->version(request());

        return [
            'X-Inertia'         => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Requested-With'  => 'XMLHttpRequest',
        ];
    }

    public function test_admin_login_from_shop_forces_full_page_load_of_dashboard(): void
    {
        $admin = $this->makeUser('admin');

        $response = $this->post(route('login.post'), [
            'email'    => $admin->email,
            'password' => 'secret123',
        ], $this->inertiaHeaders());

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_login_without_inertia_still_redirects_to_dashboard(): void
    {
        $admin = $this->makeUser('manager');

        $response = $this->post(route('login.post'), [
            'email'    => $admin->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_logged_in_admin_visiting_login_page_gets_full_page_load(): void
    {
        $admin = $this->makeUser('staff');

        $response = $this->actingAs($admin)->get(route('login'), $this->inertiaHeaders());

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', route('admin.dashboard'));
    }

    public function test_customer_login_from_shop_stays_inside_the_shop(): void
    {
        $customer = $this->makeUser('customer');

        $response = $this->post(route('login.post'), [
            'email'    => $customer->email,
            'password' => 'secret123',
        ], $this->inertiaHeaders());

        $response->assertRedirect(route('home'));
    }
}
