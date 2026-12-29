<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Models\HotelProfile;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class HotelProfileController extends Controller
{
    /** Ukuran logo maksimum dalam kilobyte. */
    private const MAX_LOGO_KILOBYTES = 512;

    public function edit(): View
    {
        return view('hms.settings.hotel', [
            'profile' => HotelProfile::current(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.self::MAX_LOGO_KILOBYTES],
        ]);

        $profile = HotelProfile::current();
        $profile->name = $validated['name'];

        $logoChanged = false;
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $profile->logo_mime = $file->getMimeType();
            $profile->logo_base64 = base64_encode((string) file_get_contents($file->getRealPath()));
            $logoChanged = true;
        }

        $profile->save();

        $audit->log('hotel_profile.updated', $profile, [
            'name' => $profile->name,
            'logo_changed' => $logoChanged,
        ]);

        return redirect()->route('settings.hotel.edit')->with('success', 'Profil hotel disimpan.');
    }

    /**
     * Logo ditampilkan di halaman login, sehingga rute ini tidak memerlukan login.
     */
    public function logo(): Response
    {
        $profile = HotelProfile::current();

        if (! $profile->hasLogo()) {
            abort(404);
        }

        return response(base64_decode((string) $profile->logo_base64), 200, [
            'Content-Type' => $profile->logo_mime,
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
