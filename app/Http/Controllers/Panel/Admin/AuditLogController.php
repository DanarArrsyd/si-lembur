<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\ListAuditLogsRequest;
use App\Models\AuditLog;
use App\Queries\AdminAuditLog;
use App\Queries\AuditLogSnapshot;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AuditLogController
{
    public function index(ListAuditLogsRequest $request, AdminAuditLog $audit): Response|RedirectResponse
    {
        $filters = $request->filters();
        $logs = $audit->page($filters);

        if ($logs->currentPage() > $logs->lastPage()) {
            return redirect()->to($logs->url($logs->lastPage()));
        }

        return Inertia::render('panel/admin/audit-logs', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => $audit->actions(),
            'actors' => $audit->actors(),
        ]);
    }

    public function show(ListAuditLogsRequest $request, AuditLog $auditLog, AdminAuditLog $audit, AuditLogSnapshot $snapshots): Response
    {
        $query = $request->filters();
        $page = $request->integer('page', 1);
        if ($page > 1) {
            $query['page'] = $page;
        }

        return Inertia::render('panel/admin/audit-log-detail', [
            'log' => [
                ...$audit->row($auditLog->load('user:id,name')),
                'before' => $snapshots->forAction($auditLog->action, $auditLog->before),
                'after' => $snapshots->forAction($auditLog->action, $auditLog->after),
                'reason' => in_array($auditLog->action, ['overtime.rejected', 'overtime.approval_cancelled'], true)
                    ? $auditLog->reason
                    : null,
            ],
            'backUrl' => route('panel.admin.audit-logs.index', array_filter($query, fn ($value) => $value !== null), absolute: false),
        ]);
    }
}
