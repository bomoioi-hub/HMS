<?php

namespace App\Services\Rfid;

use App\Exceptions\BusinessRuleException;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\RfidCardIssuance;
use App\Models\User;
use Illuminate\Support\Str;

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
        return $this->issue($reservation, $actor, 'auto-checkin-'.$reservation->id);
    }

    /**
     * Mengganti kartu setelah masa menginap atau kamar berubah. Kartu lama baru ditandai kedaluwarsa
     * setelah kartu pengganti terbit, sehingga tamu tidak kehilangan akses jika penerbitan gagal.
     *
     * @param  list<int>  $previousCardIds
     * @return array{issued: bool, message: string}
     */
    public function replaceAfterStayChange(Reservation $reservation, User $actor, array $previousCardIds): array
    {
        $result = $this->issue($reservation, $actor, 'auto-stay-'.$reservation->id.'-'.Str::uuid());

        if ($result['issued']) {
            $this->cards->expireActiveCards(
                $reservation,
                'Diganti kartu baru karena perubahan menginap.',
                'rfid.card_expired_on_stay_change',
                $previousCardIds,
            );
        }

        return $result;
    }

    /** @return array{issued: bool, message: string} */
    private function issue(Reservation $reservation, User $actor, string $idempotencyKey): array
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
                $idempotencyKey,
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
