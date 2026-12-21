<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_the_users_module(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_regular_users_cannot_access_the_users_module(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('users.create'))->assertForbidden();
        $this->actingAs($user)->get(route('users.edit', $user))->assertForbidden();
        $this->actingAs($user)->put(route('users.update', $user), [
            'name' => 'Otro',
            'email' => $user->email,
        ])->assertForbidden();
        $this->actingAs($user)->post(route('users.store'), [
            'name' => 'Nuevo',
            'email' => 'nuevo@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertForbidden();
    }

    public function test_admin_can_list_and_create_users(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Index')
                ->has('users', 1));

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Ana López',
                'email' => 'ana@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertRedirect(route('users.index'));

        $created = User::query()->where('email', 'ana@example.com')->first();

        $this->assertNotNull($created);
        $this->assertFalse($created->is_admin);
        $this->assertTrue($created->is_active);
    }

    public function test_admin_can_edit_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create([
            'name' => 'Ana López',
            'email' => 'ana@example.com',
        ]);

        $this->actingAs($admin)
            ->get(route('users.edit', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Edit')
                ->where('user.email', 'ana@example.com'));

        $this->actingAs($admin)
            ->put(route('users.update', $user), [
                'name' => 'Ana Pérez',
                'email' => 'ana.perez@example.com',
            ])
            ->assertRedirect(route('users.index'));

        $user->refresh();

        $this->assertSame('Ana Pérez', $user->name);
        $this->assertSame('ana.perez@example.com', $user->email);
        $this->assertTrue(password_verify('password', $user->password));
    }

    public function test_admin_can_change_a_user_password(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'password' => 'nueva-clave',
                'password_confirmation' => 'nueva-clave',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertTrue(password_verify('nueva-clave', $user->fresh()->password));
    }

    public function test_admin_can_deactivate_and_activate_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patch(route('users.status', $user), ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse($user->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('users.status', $user), ['is_active' => true])
            ->assertRedirect();

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('users.status', $admin), ['is_active' => false])
            ->assertRedirect();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_inactive_users_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_users_are_logged_out_of_protected_pages(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->get(route('clients.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_successful_login_records_the_last_login_time(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/clients');

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_unverified_users_can_access_clients(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('clients.index'))->assertOk();
    }

    public function test_registration_is_not_available(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Nuevo',
            'email' => 'nuevo@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();
    }
}
