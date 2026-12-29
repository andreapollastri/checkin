<?php

use App\Models\User;

$pages = ['/admin', '/admin/users', '/admin/users/create', '/admin/clients', '/admin/clients/create', '/admin/access-logs', '/admin/security', '/admin/branding', '/admin/updates'];

test('guests are sent to the login page', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with($pages);

test('a regular person cannot open the administration', function (string $path) {
    $this->actingAs(User::factory()->create())->get($path)->assertForbidden();
})->with($pages);

test('a suspended administrator cannot open the administration: the session ends there', function () {
    $this->actingAs(User::factory()->admin()->suspended()->create())->get('/admin')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('an administrator sees every page', function (string $path) {
    $this->actingAs(User::factory()->admin()->create())->get($path)->assertOk();
})->with($pages);

test('the sidebar links administrators to the administration', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertSee('Administration')->assertSee(route('admin.users.index'));
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('Administration');
});

test('the update status endpoint answers administrators only', function () {
    $this->actingAs(User::factory()->create())->getJson('/admin/updates/status')->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->getJson('/admin/updates/status')->assertOk()->assertJsonStructure(['busy', 'status', 'message']);
});
