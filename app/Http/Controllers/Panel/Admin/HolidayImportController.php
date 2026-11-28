<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\HolidayImportRequest;
use App\Models\User;
use App\Services\Admin\HolidayImportWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class HolidayImportController
{
    public function __construct(private readonly HolidayImportWorkflow $workflow) {}

    public function index(Request $request): Response
    {
        $token = $request->query('preview');
        $preview = is_string($token) && Str::isUuid($token)
            ? $this->workflow->review($this->actor($request), $token)
            : null;

        return Inertia::render('panel/admin/holiday-import', ['preview' => $preview]);
    }

    public function preview(HolidayImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $stage = $this->workflow->stage($this->actor($request), $file->getPathname());
        } catch (ValidationException $exception) {
            return to_route('panel.admin.holidays.import.index', status: 303)->withErrors($exception->errors());
        }

        return to_route('panel.admin.holidays.import.index', ['preview' => $stage->id], 303);
    }

    public function confirm(HolidayImportRequest $request): RedirectResponse
    {
        $token = (string) $request->string('token');

        try {
            $result = $this->workflow->confirm($this->actor($request), $token);
        } catch (ValidationException $exception) {
            return to_route('panel.admin.holidays.import.index', ['preview' => $token], 303)->withErrors($exception->errors());
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result === null
                ? 'Impor ini sudah disimpan.'
                : "Impor selesai. {$result['create']} ditambah, {$result['update']} diperbarui, {$result['unchanged']} tetap.",
        ]);

        return to_route('panel.admin.holidays.index', status: 303);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
