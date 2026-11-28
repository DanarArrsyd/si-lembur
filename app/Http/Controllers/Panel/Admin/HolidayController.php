<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel\Admin;

use App\Http\Requests\Panel\Admin\SaveHolidayRequest;
use App\Models\Holiday;
use App\Models\User;
use App\Services\Admin\OvertimeCalendar;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class HolidayController
{
    public function __construct(private readonly OvertimeCalendar $calendar) {}

    public function index(Settings $settings): Response
    {
        return Inertia::render('panel/admin/holidays', [
            'holidays' => Holiday::query()->orderBy('date')->get(['id', 'date', 'name'])
                ->map(fn (Holiday $holiday) => [
                    'id' => $holiday->id,
                    'date' => $holiday->date->toDateString(),
                    'name' => $holiday->name,
                ]),
            'weeklyRestDays' => $settings->weeklyRestDays(),
        ]);
    }

    public function store(SaveHolidayRequest $request): RedirectResponse
    {
        return $this->apply(fn () => $this->calendar->save(
            $this->actor($request), (string) $request->string('date'), (string) $request->string('name'),
        ), 'Hari libur ditambahkan.');
    }

    public function update(SaveHolidayRequest $request, Holiday $holiday): RedirectResponse
    {
        return $this->apply(fn () => $this->calendar->save(
            $this->actor($request), (string) $request->string('date'), (string) $request->string('name'), $holiday,
        ), 'Hari libur disimpan.');
    }

    public function delete(Request $request, Holiday $holiday): RedirectResponse
    {
        return $this->apply(fn () => $this->calendar->delete($this->actor($request), $holiday), 'Hari libur dihapus.');
    }

    public function weeklyRest(SaveHolidayRequest $request): RedirectResponse
    {
        return $this->apply(
            fn () => $this->calendar->setWeeklyRestDays($this->actor($request), $request->days()),
            'Hari istirahat mingguan disimpan.',
        );
    }

    /** @param callable(): void $mutation */
    private function apply(callable $mutation, string $message): RedirectResponse
    {
        $redirect = to_route('panel.admin.holidays.index', status: 303);

        try {
            $mutation();
        } catch (ValidationException $exception) {
            return $redirect->withErrors($exception->errors());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $redirect;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
