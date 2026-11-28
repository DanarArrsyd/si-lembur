<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\SaveOvertimeSettingsRequest;
use App\Models\User;
use App\Services\Admin\OvertimeSettings;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class OvertimeSettingsController
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('panel/admin/settings', ['settings' => $settings->overtimeRules()]);
    }

    public function update(SaveOvertimeSettingsRequest $request, OvertimeSettings $settings): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $settings->update($actor, $request->settings());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan lembur disimpan.']);

        return to_route('panel.admin.settings.index', status: 303);
    }
}
