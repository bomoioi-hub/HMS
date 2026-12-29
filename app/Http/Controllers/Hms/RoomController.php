<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Housekeeping\RoomStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RoomController extends Controller
{
    public function index(Request $request, RoomStatusService $service): View
    {
        $rooms = Room::query()
            ->with('roomType')
            ->withExists(['reservations as has_in_house_guest' => fn ($q) => $q->where('status', Reservation::CHECKED_IN)])
            ->orderBy('number')
            ->get();

        return view('hms.rooms.index', [
            'rooms' => $rooms,
            'statusLabels' => Room::STATUS_LABELS,
            'statusColors' => Room::STATUS_COLORS,
            'statusOptions' => $rooms->mapWithKeys(fn (Room $room) => [
                $room->id => $service->manualOptions($room, $request->user(), (bool) $room->has_in_house_guest),
            ]),
        ]);
    }

    public function updateStatus(Request $request, Room $room, RoomStatusService $service): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(Room::STATUS_LABELS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $service->changeManually($room, $validated['status'], $request->user(), $validated['note'] ?? null);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Status kamar '.$room->number.' diperbarui menjadi '.Room::STATUS_LABELS[$validated['status']].'.');
    }
}
