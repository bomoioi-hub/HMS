<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\HousekeepingTask;
use App\Models\InspectionPhoto;
use App\Models\LostItem;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingTaskService;
use App\Services\Housekeeping\InspectionService;
use App\Services\Housekeeping\RoomSupplyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HousekeepingController extends Controller
{
    public function index(): View
    {
        $openTasks = HousekeepingTask::query()
            ->with(['room.roomType', 'assignee'])
            ->whereIn('status', HousekeepingTask::OPEN_STATUSES)
            ->orderBy('created_at')
            ->get();

        $dirtyRooms = Room::query()
            ->where('status', Room::VACANT_DIRTY)
            ->where('is_active', true)
            ->orderBy('number')
            ->get();

        $readyRooms = Room::query()
            ->where('status', Room::INSPECTED_READY)
            ->orderBy('number')
            ->get();

        $employees = User::role('Housekeeping Staff')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('hms.housekeeping.index', [
            'openIssues' => RoomIssue::with('room', 'reporter')->where('status', RoomIssue::STATUS_OPEN)->orderBy('created_at')->get(),
            'issueTypes' => RoomIssue::TYPE_LABELS,
            'storedItems' => LostItem::with('room')->where('status', LostItem::STATUS_STORED)->orderBy('found_at')->get(),
            'allRooms' => Room::where('is_active', true)->orderBy('number')->get(),
            'openTasks' => $openTasks,
            'dirtyRooms' => $dirtyRooms,
            'readyRooms' => $readyRooms,
            'employees' => $employees,
            'taskLabels' => HousekeepingTask::STATUS_LABELS,
        ]);
    }

    public function assign(Request $request, HousekeepingTaskService $service): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $room = Room::findOrFail($validated['room_id']);
        $employee = User::findOrFail($validated['user_id']);

        try {
            $service->assign($room, $employee, $request->user(), $validated['notes'] ?? null);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kamar '.$room->number.' ditugaskan kepada '.$employee->name.'.');
    }

    public function start(Request $request, HousekeepingTask $task, HousekeepingTaskService $service): RedirectResponse
    {
        try {
            $service->start($task, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembersihan kamar '.$task->room->number.' dimulai.');
    }

    public function recordSupplies(Request $request, HousekeepingTask $task, RoomSupplyService $service): RedirectResponse
    {
        try {
            $lines = $service->recordCleaningSupplies($task, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pemakaian linen kamar '.$task->room->number.' tercatat untuk '.$lines.' jenis barang.');
    }

    public function finish(Request $request, HousekeepingTask $task, HousekeepingTaskService $service): RedirectResponse
    {
        try {
            $service->finishCleaning($task, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kamar '.$task->room->number.' ditandai selesai dibersihkan dan menunggu inspeksi.');
    }

    public function inspectForm(HousekeepingTask $task): View|RedirectResponse
    {
        if ($task->status !== HousekeepingTask::STATUS_AWAITING_INSPECTION) {
            return redirect()->route('housekeeping.index')
                ->with('error', 'Kamar belum ditandai selesai dibersihkan.');
        }

        return view('hms.housekeeping.inspect', ['task' => $task->load('room.roomType', 'assignee')]);
    }

    public function inspect(Request $request, HousekeepingTask $task, InspectionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'result' => ['required', 'in:passed,failed'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ]);

        try {
            $service->record(
                $task,
                $request->user(),
                $validated['result'],
                $validated['remarks'] ?? null,
                $request->file('photos'),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $message = $validated['result'] === 'passed'
            ? 'Inspeksi lolos. Kamar '.$task->room->number.' menunggu persetujuan supervisor sebagai kamar siap jual.'
            : 'Inspeksi gagal. Temuan dikembalikan kepada staf kebersihan.';

        return redirect()->route('housekeeping.index')->with('success', $message);
    }

    /**
     * Foto inspeksi disajikan dari disk privat. Tidak ada tautan publik.
     */
    public function photo(InspectionPhoto $photo): StreamedResponse|Response
    {
        abort_unless(Storage::disk(InspectionService::DISK)->exists($photo->path), 404);

        return Storage::disk(InspectionService::DISK)->response($photo->path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
