<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\ConfirmEmployeeImportRequest;
use App\Http\Requests\Panel\Admin\PreviewEmployeeImportRequest;
use App\Models\User;
use App\Services\Admin\EmployeeImportWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeImportController
{
    public function __construct(private readonly EmployeeImportWorkflow $workflow) {}

    public function index(Request $request): Response
    {
        $token = $request->query('preview');
        $preview = is_string($token) && Str::isUuid($token)
            ? $this->workflow->review($this->actor($request), $token)
            : null;

        return Inertia::render('panel/admin/employee-import', ['preview' => $preview]);
    }

    public function preview(PreviewEmployeeImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $stage = $this->workflow->stage($this->actor($request), $file->getPathname());
        } catch (ValidationException $exception) {
            return to_route('panel.admin.employees.import.index', status: 303)->withErrors($exception->errors());
        }

        return to_route('panel.admin.employees.import.index', ['preview' => $stage->id], 303);
    }

    public function confirm(ConfirmEmployeeImportRequest $request): RedirectResponse
    {
        $token = (string) $request->string('token');

        try {
            $result = $this->workflow->confirm($this->actor($request), $token);
        } catch (ValidationException $exception) {
            return to_route('panel.admin.employees.import.index', ['preview' => $token], 303)->withErrors($exception->errors());
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result === null
                ? 'Impor ini sudah disimpan.'
                : "Impor selesai. {$result['created']} ditambah, {$result['updated']} diperbarui, {$result['unchanged']} tetap.",
        ]);

        return to_route('panel.admin.employees.index', status: 303);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
