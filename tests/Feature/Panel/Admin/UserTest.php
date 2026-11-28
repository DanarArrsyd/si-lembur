<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

const USERS_URL = '/panel/admin/users';

it('limits the list and every account action to active admins', function () {
    $target = User::factory()->create();
    $url = USERS_URL.'/'.$target->id;
    $this->get(USERS_URL)->assertRedirect('/login');

    $this->actingAs(User::factory()->supervisor()->create())->get(USERS_URL)->assertForbidden();
    $this->post(USERS_URL, [])->assertForbidden();
    $this->patch($url, [])->assertForbidden();
    $this->patch($url.'/status', [])->assertForbidden();
    $this->patch($url.'/password', [])->assertForbidden();

    $this->actingAs(User::factory()->admin()->create(['is_active' => false]))
        ->get(USERS_URL)->assertRedirect('/login');
});

it('creates both roles with a canonical username and exposes only administrative fields', function () {
    $admin = User::factory()->admin()->create();
    $department = Department::factory()->create();
    $this->actingAs($admin)->post(USERS_URL, [
        'name' => 'Admin Uji', 'username' => '  ADMIN.UJI  ', 'role' => 'ADMIN',
        'department_id' => $department->id, 'password' => 'kata-sandi-uji',
    ])->assertRedirect(USERS_URL)->assertSessionHasNoErrors();
    $this->post(USERS_URL, [
        'name' => 'Supervisor Uji', 'username' => 'SUPERVISOR.UJI', 'role' => 'SUPERVISOR',
        'department_id' => $department->id, 'password' => 'kata-sandi-uji',
    ])->assertRedirect(USERS_URL)->assertSessionHasNoErrors();

    $created = User::query()->where('username', 'admin.uji')->sole();
    expect($created->department_id)->toBeNull()
        ->and($created->role)->toBe(UserRole::ADMIN)
        ->and(Hash::check('kata-sandi-uji', $created->password))->toBeTrue();
    $this->assertDatabaseHas('users', ['username' => 'supervisor.uji', 'department_id' => $department->id, 'role' => 'SUPERVISOR']);
    $this->get(USERS_URL)->assertInertia(fn (Assert $page) => $page
        ->component('panel/admin/users')
        ->has('users', 3)
        ->missing('users.0.password')
        ->missing('users.0.remember_token')
        ->missing('users.0.email'));
    expect(AuditLog::query()->where('action', 'user.created')->count())->toBe(2);
    $snapshot = AuditLog::query()->where('auditable_id', $created->id)->sole()->after;
    expect(array_keys($snapshot ?? []))->toEqualCanonicalizing(['name', 'username', 'role', 'department_id', 'is_active']);
});

it('validates case-insensitive uniqueness and department eligibility', function () {
    $admin = User::factory()->admin()->create(['username' => 'Admin.Existing']);
    $inactive = Department::factory()->create(['is_active' => false]);
    $payload = ['name' => 'Akun Uji', 'role' => 'SUPERVISOR', 'password' => 'kata-sandi-uji'];
    $this->actingAs($admin)->post(USERS_URL, [
        ...$payload, 'username' => 'ADMIN.EXISTING',
    ])->assertSessionHasErrors(['username', 'department_id']);
    $this->post(USERS_URL, [
        ...$payload, 'username' => 'supervisor.baru', 'department_id' => $inactive->id,
    ])->assertSessionHasErrors('department_id');
    $this->post(USERS_URL, [
        ...$payload, 'username' => 'supervisor.baru', 'department_id' => $inactive->id,
        'password' => str_repeat('é', 37),
    ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
    $this->assertDatabaseCount('users', 1);
});

it('edits roles, reserves one active supervisor slot, and reactivates an account in place', function () {
    $admin = User::factory()->create();
    $other = User::factory()->create();
    $department = Department::factory()->create();
    $supervisor = User::factory()->supervisor($department)->create();
    $url = USERS_URL.'/'.$other->id;
    $payload = ['name' => 'Nama Baru', 'username' => $other->username, 'role' => 'SUPERVISOR', 'department_id' => $department->id];

    $this->actingAs($admin)->patch($url, $payload)->assertSessionHasErrors('department_id');
    $this->patch(USERS_URL.'/'.$supervisor->id.'/status', ['is_active' => false])->assertSessionHasNoErrors();
    $this->patch($url, $payload)->assertSessionHasNoErrors();
    $this->patch(USERS_URL.'/'.$supervisor->id.'/status', ['is_active' => true])->assertSessionHasErrors('is_active');
    $this->patch($url, [...$payload, 'role' => 'ADMIN'])->assertSessionHasNoErrors();
    $this->patch(USERS_URL.'/'.$supervisor->id.'/status', ['is_active' => true])->assertSessionHasNoErrors();

    expect($other->refresh()->department_id)->toBeNull()
        ->and($other->role)->toBe(UserRole::ADMIN)
        ->and($supervisor->refresh()->is_active)->toBeTrue();
    $this->assertDatabaseCount('users', 3);
    expect(AuditLog::query()->where('action', 'user.updated')->count())->toBe(2);
});

it('preserves the last active admin across role and status changes', function () {
    $admin = User::factory()->create();
    User::factory()->create(['is_active' => false]);
    $url = USERS_URL.'/'.$admin->id;
    $this->actingAs($admin)->patch($url.'/status', ['is_active' => false])->assertSessionHasErrors('is_active');
    $this->patch($url, [
        'name' => $admin->name, 'username' => $admin->username, 'role' => 'SUPERVISOR',
        'department_id' => Department::factory()->create()->id,
    ])->assertSessionHasErrors('role');

    expect($admin->refresh()->is_active)->toBeTrue()->and($admin->role)->toBe(UserRole::ADMIN);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('resets the password and removes only the target sessions and remember token', function () {
    $admin = User::factory()->create();
    $target = User::factory()->supervisor()->create(['remember_token' => 'old-test-token']);
    DB::table('sessions')->insert([
        ['id' => 'target-one', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'target-two', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'admin-session', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()],
    ]);
    $oldCookie = $target->id.'|'.$target->remember_token.'|'.$target->password;
    $cookieName = Auth::guard('web')->getRecallerName();

    $this->actingAs($admin)->patch(USERS_URL.'/'.$target->id.'/password', ['password' => 'pengganti-uji-123'])
        ->assertRedirect(USERS_URL)->assertSessionHasNoErrors();

    expect(Hash::check('pengganti-uji-123', $target->refresh()->password))->toBeTrue()
        ->and($target->remember_token)->not->toBe('old-test-token');
    $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    $this->assertDatabaseHas('sessions', ['id' => 'admin-session']);
    $log = AuditLog::query()->where('action', 'user.password_reset')->sole();
    expect($log->before)->toBeNull()->and($log->after)->toBeNull()->and($log->user_id)->toBe($admin->id);

    Auth::guard('web')->forgetUser();
    $this->withCookie($cookieName, $oldCookie)->get('/panel')->assertRedirect('/login');
});

it('ends the current session when an admin resets their own password', function () {
    $admin = User::factory()->create();
    $this->actingAs($admin)->patch(USERS_URL.'/'.$admin->id.'/password', [
        'password' => 'pengganti-uji-123',
    ])->assertRedirect('/login');
    $this->assertGuest();
    expect(Hash::check('pengganti-uji-123', $admin->refresh()->password))->toBeTrue();
});

it('redirects an admin who changes their own role to the dashboard', function () {
    $admin = User::factory()->create();
    User::factory()->create();
    $department = Department::factory()->create();
    $this->actingAs($admin)->patch(USERS_URL.'/'.$admin->id, [
        'name' => $admin->name, 'username' => $admin->username, 'role' => 'SUPERVISOR',
        'department_id' => $department->id,
    ])->assertRedirect('/panel');
    expect($admin->refresh()->role)->toBe(UserRole::SUPERVISOR);
});

it('uses the entire submitted password as plaintext even when it resembles a password hash', function () {
    $admin = User::factory()->admin()->create();
    $literalPassword = Hash::make('plaintext-for-test');
    $this->actingAs($admin)->post(USERS_URL, [
        'name' => 'Admin Uji', 'username' => 'admin.uji', 'role' => 'ADMIN', 'password' => $literalPassword,
    ])->assertSessionHasNoErrors();

    $target = User::query()->where('username', 'admin.uji')->sole();
    expect(Hash::check($literalPassword, $target->password))->toBeTrue();

    $replacement = Hash::make('replacement-for-test');
    $this->patch(USERS_URL.'/'.$target->id.'/password', ['password' => $replacement])->assertSessionHasNoErrors();
    expect(Hash::check($replacement, $target->refresh()->password))->toBeTrue();
});
