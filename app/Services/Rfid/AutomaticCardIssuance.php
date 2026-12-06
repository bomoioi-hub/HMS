<?php

namespace App\Services\Rfid;

use App\Exceptions\BusinessRuleException;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\RfidCardIssuance;
use App\Models\User;

/**
 * Menerbitkan kartu secara otomatis setelah check-in. Tahap ini hanya memakai encoder simulasi.
 * Encoder fisik tidak pernah dipakai otomatis, sehingga penulisan kartu sungguhan tetap dilakukan staf.
 * Kegagalan di sini tidak membatalkan check-in. Staf menerbitkan kartu secara manual.
 */
class AutomaticCardIssuance
{
    public function __construct(private readonly RfidCardService $cards) {}

    /**
     * @return array{issued: bool, message: string}
     */
    public function issueAfterCheckIn(Reservation $reservation, User $actor): array
    {
        if (! $actor->can('rfid.issue')) {
            return $this->manual('Anda tidak berwenang menerbitkan kartu.');
        }

        $encoder = HardwareDevice::query()
            ->where('category', 'rfid_encoder')
            ->where('is_active', true)
            ->where('mode', HardwareDevice::MODE_SIMULATION)
            ->orderBy('id')
            ->first();

        if ($encoder === null) {
            return $this->manual('Belum ada encoder simulasi yang aktif.');
        }

        try {
            $issuance = $this->cards->issue(
                $reservation,
                $encoder,
                $actor,
                'auto-checkin-'.$reservation->id,
            );
        } catch (BusinessRuleException $e) {
            return $this->manual($e->getMessage());
        }

        if ($issuance->status !== RfidCardIssuance::SUCCESS) {
            return $this->manual('Penulisan kartu gagal.');
        }

        return [
            'issued' => true,
            'message' => 'Kartu simulasi diterbitkan otomatis.',
        ];
    }

    /** @return array{issued: bool, message: string} */
    private function manual(string $reason): array
    {
        return [
            'issued' => false,
            'message' => 'Kartu belum diterbitkan: '.$reason.' Terbitkan kartu secara manual dari menu RFID.',
        ];
    }
}
