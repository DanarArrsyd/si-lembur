<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

const AUDIT_LOGS_URL = '/panel/admin/audit-logs';

function adminAuditEvent(string $action, string $at = '2026-11-28 09:00:00', array $data = []): AuditLog
{
    $log = new AuditLog(['action' => $action, ...$data]);
    $log->setCreatedAt($at);
    $log->save();

    return $log;
}

it('restricts the read-only audit log and detail to active admins', function () {
    $log = adminAuditEvent('overtime.submitted');
    $detail = AUDIT_LOGS_URL.'/'.$log->id;
    $this->get(AUDIT_LOGS_URL)->assertRedirect('/login');
    $this->get($detail)->assertRedirect('/login');

    $this->actingAs(User::factory()->supervisor()->create())->get(AUDIT_LOGS_URL)->assertForbidden();
    $this->get($detail)->assertForbidden();
    $this->actingAs(User::factory()->create(['is_active' => false]))->get($detail)->assertRedirect('/login');

    $this->actingAs(User::factory()->create());
    $this->get(AUDIT_LOGS_URL.'/999999')->assertNotFound();
    $this->patch($detail, [])->assertMethodNotAllowed();
    $this->delete($detail)->assertMethodNotAllowed();
    $this->assertDatabaseCount('audit_logs', 1);
});

it('combines filters using an inclusive WIB date range and identifies public actions', function () {
    $actor = User::factory()->create();
    $other = User::factory()->create();
    $first = adminAuditEvent('holiday.updated', '2026-11-27 00:00:00', ['user_id' => $actor->id]);
    $last = adminAuditEvent('holiday.updated', '2026-11-28 23:59:59', ['user_id' => $actor->id]);
    adminAuditEvent('holiday.updated', '2026-11-26 23:59:59', ['user_id' => $actor->id]);
    adminAuditEvent('holiday.updated', '2026-11-29 00:00:00', ['user_id' => $actor->id]);
    adminAuditEvent('holiday.updated', '2026-11-28 12:00:00', ['user_id' => $other->id]);
    adminAuditEvent('employee.updated', '2026-11-28 12:00:00', ['user_id' => $actor->id]);
    $public = adminAuditEvent('overtime.submitted');

    $this->actingAs($actor)->get(AUDIT_LOGS_URL.'?action=holiday.updated&actor='.$actor->id.'&from=2026-11-27&to=2026-11-28')
        ->assertInertia(fn (Assert $page) => $page->component('panel/admin/audit-logs')
            ->where('logs.total', 2)->where('logs.data.0.id', $last->id)->where('logs.data.1.id', $first->id)
            ->where('logs.data.0.created_at', '2026-11-28 23:59:59')
            ->where('logs.data.0.actor.name', $actor->name)
            ->where('filters.from', '2026-11-27')->where('filters.to', '2026-11-28'));

    $this->get(AUDIT_LOGS_URL.'?actor=none&action=overtime.submitted')->assertInertia(fn (Assert $page) => $page
        ->where('logs.total', 1)->where('logs.data.0.id', $public->id)->where('logs.data.0.actor', null));
    $this->get(AUDIT_LOGS_URL.'/'.$public->id)->assertInertia(fn (Assert $page) => $page->component('panel/admin/audit-log-detail')
        ->where('log.actor', null)->where('log.action', 'overtime.submitted'));
    $this->get(AUDIT_LOGS_URL.'?from=2026-11-29&to=2026-11-28')
        ->assertRedirect(AUDIT_LOGS_URL)->assertSessionHasErrors('to');
    $this->get(AUDIT_LOGS_URL.'?from=2026-02-30')->assertSessionHasErrors('from');
    $this->get(AUDIT_LOGS_URL.'?from=2026-11-28')->assertSessionHasNoErrors();
    $this->get(AUDIT_LOGS_URL.'?to=2026-11-28')->assertSessionHasNoErrors();
});

it('orders same-second events by descending id and preserves validated filters across pages and detail', function () {
    $actor = User::factory()->create();
    $ids = [];
    for ($index = 0; $index < 26; $index++) {
        $ids[] = adminAuditEvent('holiday.updated', data: ['user_id' => $actor->id])->id;
    }
    $query = 'action=holiday.updated&actor='.$actor->id.'&from=2026-11-28&to=2026-11-28';
    $this->actingAs($actor)->get(AUDIT_LOGS_URL.'?'.$query.'&extra=drop')
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 26)
            ->where('logs.data.0.id', $ids[25])->where('logs.data.24.id', $ids[1])
            ->where('logs.next_page_url', fn (string $url) => str_ends_with($url, $query.'&page=2')));
    $this->get(AUDIT_LOGS_URL.'?'.$query.'&page=2')->assertInertia(fn (Assert $page) => $page
        ->where('logs.current_page', 2)->has('logs.data', 1)->where('logs.data.0.id', $ids[0]));
    $this->get(AUDIT_LOGS_URL.'/'.$ids[0].'?'.$query.'&page=2')->assertInertia(fn (Assert $page) => $page
        ->where('backUrl', AUDIT_LOGS_URL.'?'.$query.'&page=2'));
});

it('exposes only allowlisted fields and types from historical snapshots', function () {
    $actor = User::factory()->create();
    $log = adminAuditEvent('employee.updated', data: [
        'user_id' => $actor->id, 'auditable_type' => Employee::class, 'auditable_id' => 45,
        'before' => ['name' => 'Nama Lama', 'nik' => 'nik-private-fixture', 'password' => 'password-private-fixture', 'department_id' => 'misfiled-private-fixture'],
        'after' => [
            'name' => '<b>Nama baru</b>', 'department_id' => 7,
            'is_active' => ['token' => 'nested-private-fixture'],
        ],
        'reason' => 'reason-private-fixture', 'ip' => '192.0.2.42', 'user_agent' => 'agent-private-fixture',
    ]);
    $this->actingAs($actor)->get(AUDIT_LOGS_URL)
        ->assertInertia(fn (Assert $page) => $page->missing('logs.data.0.before')->missing('logs.data.0.after')
            ->missing('logs.data.0.ip')->missing('logs.data.0.user_agent'));
    $response = $this->get(AUDIT_LOGS_URL.'/'.$log->id);
    $response->assertInertia(fn (Assert $page) => $page
        ->where('log.subject', ['type' => 'Karyawan', 'id' => 45])
        ->where('log.before', ['name' => 'Nama Lama'])
        ->where('log.after', ['name' => '<b>Nama baru</b>', 'department_id' => 7])
        ->where('log.reason', null)->missing('log.ip')->missing('log.user_agent'));
    $response->assertDontSee('nik-private-fixture')->assertDontSee('password-private-fixture')
        ->assertDontSee('nested-private-fixture')->assertDontSee('reason-private-fixture')->assertDontSee('misfiled-private-fixture')
        ->assertDontSee('192.0.2.42')->assertDontSee('agent-private-fixture');
});

it('sanitizes calendar batches and omits snapshots for authentication and unknown events', function () {
    $actor = User::factory()->create();
    $import = adminAuditEvent('holiday.imported', data: ['after' => [
        'create' => 1,
        'holidays' => [['date' => '2026-12-24', 'name' => 'Libur', 'secret' => 'private-fixture']],
    ]]);
    $login = adminAuditEvent('auth.login_failed', data: ['after' => ['name' => 'private-fixture'], 'reason' => 'private-fixture']);
    $unknown = adminAuditEvent('legacy.event', data: ['after' => ['name' => 'private-fixture']]);
    $this->actingAs($actor)->get(AUDIT_LOGS_URL.'/'.$import->id)->assertInertia(fn (Assert $page) => $page
        ->where('log.after', ['create' => 1, 'holidays' => [['date' => '2026-12-24', 'name' => 'Libur']]]));
    foreach ([$login, $unknown] as $log) {
        $this->get(AUDIT_LOGS_URL.'/'.$log->id)->assertInertia(fn (Assert $page) => $page
            ->where('log.after', null)->where('log.reason', null))->assertDontSee('private-fixture');
    }
});
