<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\LostItem;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Services\Housekeeping\RoomIssueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HousekeepingIssueController extends Controller
{
    public function storeIssue(Request $request, RoomIssueService $service): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'issue_type' => ['required', 'in:maintenance,discrepancy'],
            'description' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $service->reportIssue(Room::findOrFail($validated['room_id']), $validated['issue_type'], $validated['description'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Masalah kamar dicatat.');
    }

    public function resolveIssue(Request $request, RoomIssue $issue, RoomIssueService $service): RedirectResponse
    {
        $validated = $request->validate(['resolution_note' => ['nullable', 'string', 'max:500']]);

        try {
            $service->resolveIssue($issue, $request->user(), $validated['resolution_note'] ?? null);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Masalah kamar '.$issue->room->number.' ditutup.');
    }

    public function storeLostItem(Request $request, RoomIssueService $service): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'description' => ['required', 'string', 'max:500'],
            'location_note' => ['nullable', 'string', 'max:255'],
        ]);

        $room = isset($validated['room_id']) ? Room::find($validated['room_id']) : null;
        $service->registerLostItem($room, $validated['description'], $validated['location_note'] ?? null, $request->user());

        return back()->with('success', 'Barang temuan dicatat dan disimpan.');
    }

    public function releaseLostItem(Request $request, LostItem $item, RoomIssueService $service): RedirectResponse
    {
        $validated = $request->validate(['claimant_name' => ['required', 'string', 'max:150']]);

        try {
            $service->releaseLostItem($item, $validated['claimant_name'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Barang temuan diserahkan kepada '.$validated['claimant_name'].'.');
    }
}
