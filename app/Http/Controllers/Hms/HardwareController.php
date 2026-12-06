<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Models\HardwareDevice;
use App\Models\HardwareLog;
use App\Services\Hardware\Exceptions\HardwareException;
use App\Services\Hardware\HardwareManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;

class HardwareController extends Controller
{
    public function index(): View
    {
        return view('hms.hardware.index', [
            'devices' => HardwareDevice::with('vendor')->orderBy('category')->orderBy('name')->get(),
            'logs' => HardwareLog::with('device')->latest('created_at')->limit(25)->get(),
            'statusLabels' => HardwareDevice::STATUS_LABELS,
        ]);
    }

    public function test(HardwareDevice $device, HardwareManager $hardware): RedirectResponse
    {
        try {
            $result = $hardware->deviceInterface($device)->testConnection($device);
        } catch (HardwareException $e) {
            $device->update(['status' => HardwareDevice::STATUS_INTEGRATION_PENDING]);
            $this->log($device, 'error', $e->getMessage());

            return back()->with('error', 'Uji koneksi "'.$device->name.'" gagal: '.$e->getMessage());
        }

        $device->update([
            'status' => $result->online
                ? ($device->isSimulation() ? HardwareDevice::STATUS_SIMULATION_MODE : HardwareDevice::STATUS_ONLINE)
                : HardwareDevice::STATUS_OFFLINE,
            'last_seen_at' => $result->online ? Carbon::now() : $device->last_seen_at,
        ]);

        $this->log($device, $result->online ? 'info' : 'warning', $result->message);

        return back()->with($result->online ? 'success' : 'error', $result->message);
    }

    private function log(HardwareDevice $device, string $level, string $message): void
    {
        HardwareLog::create([
            'device_id' => $device->id,
            'level' => $level,
            'message' => mb_substr($message, 0, 500),
            'created_at' => Carbon::now(),
        ]);
    }
}
