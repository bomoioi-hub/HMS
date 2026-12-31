<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Services\Audit\AuditLogger;
use App\Services\Reservations\GuestHistoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GuestController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $guests = Guest::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('full_name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%")
                        ->orWhere('phone', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('full_name')
            ->paginate(20)
            ->withQueryString();

        return view('hms.guests.index', ['guests' => $guests, 'search' => $search]);
    }

    public function create(): View
    {
        return view('hms.guests.create');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $guest = Guest::create($this->validated($request));
        $audit->log('guest.created', $guest);

        return redirect()->route('guests.index')
            ->with('success', 'Data tamu '.$guest->full_name.' berhasil disimpan.');
    }

    public function show(Guest $guest, GuestHistoryService $history): View
    {
        return view('hms.guests.show', [
            'guest' => $guest,
            'summary' => $history->summarize($guest),
            'reservations' => $guest->reservations()->with(['room', 'roomType'])->orderByDesc('check_in_date')->orderByDesc('id')->paginate(15),
        ]);
    }

    public function edit(Guest $guest): View
    {
        return view('hms.guests.edit', ['guest' => $guest]);
    }

    public function update(Request $request, Guest $guest, AuditLogger $audit): RedirectResponse
    {
        $guest->fill($this->validated($request));
        // Hanya nama kolom yang dicatat, agar data pribadi tamu tidak tersalin ke jejak audit.
        $changed = array_keys($guest->getDirty());
        $guest->save();
        $audit->log('guest.updated', $guest, ['fields' => $changed]);

        return redirect()->route('guests.show', $guest)->with('success', 'Data tamu '.$guest->full_name.' diperbarui.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'id_type' => ['nullable', 'in:KTP,Paspor,SIM,Lainnya'],
            'id_number' => ['nullable', 'string', 'max:64'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:500'],
            'corporate_name' => ['nullable', 'string', 'max:150'],
            'is_vip' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return [...$validated, 'is_vip' => $request->boolean('is_vip')];
    }
}
