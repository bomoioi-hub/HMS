<?php

namespace App\Services\Folio;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Housekeeping\RoomStatusService;
use App\Services\Tax\TaxService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckInService
{
    public function __construct(
        private readonly FolioService $folios,
        private readonly RoomStatusService $rooms,
        private readonly AuditLogger $audit,
        private readonly TaxService $tax,
    ) {}

    /**
     * Check-in mengubah reservasi menjadi checked_in, kamar menjadi Terisi, dan membuka folio
     * dengan biaya kamar (jumlah malam × tarif) serta deposit bila ada.
     */
    public function checkIn(Reservation $reservation, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $actor) {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== Reservation::CONFIRMED) {
                throw new BusinessRuleException('Hanya reservasi terkonfirmasi yang dapat check-in. Status saat ini: '.$reservation->statusLabel().'.');
            }

            // Perbandingan memakai string tanggal (Y-m-d) agar tidak terpengaruh zona waktu objek Carbon.
            $today = Carbon::now('Asia/Jakarta')->toDateString();

            if ($reservation->check_in_date->toDateString() > $today) {
                throw new BusinessRuleException('Check-in belum dapat dilakukan. Tanggal masuk: '.$reservation->check_in_date->format('d-m-Y').'.');
            }

            if ($reservation->check_out_date->toDateString() <= $today) {
                throw new BusinessRuleException('Tanggal check-out reservasi sudah lewat. Perbarui reservasi terlebih dahulu.');
            }

            $room = Room::query()->lockForUpdate()->find($reservation->room_id);
            if (! $room) {
                throw new BusinessRuleException('Kamar belum ditetapkan untuk reservasi ini.');
            }

            if (! in_array($room->status, [Room::VACANT_CLEAN, Room::RESERVED], true)) {
                throw new BusinessRuleException(
                    'Kamar '.$room->number.' belum siap ('.$room->statusLabel().'). Selesaikan housekeeping sebelum check-in.'
                );
            }

            // Tarif service charge dan PBJT wajib tersedia sebelum kamar diubah. Tanpa keduanya,
            // check-in ditolak agar biaya tidak dibukukan dengan angka yang belum ditetapkan.
            $nights = $reservation->nights();
            $roomCharge = $reservation->totalRoomCharge();
            $today = Carbon::now('Asia/Jakarta');
            $serviceRate = (float) $roomCharge > 0
                ? $this->tax->requireRate(TaxCategory::SERVICE_CHARGE, config('hms.tax_region'), $today)
                : null;
            $taxRate = (float) $roomCharge > 0
                ? $this->tax->requireRate(TaxCategory::HOTEL, config('hms.tax_region'), $today)
                : null;

            $this->rooms->transition($room, Room::OCCUPIED, $actor, 'Check-in '.$reservation->code);

            $reservation->update(['status' => Reservation::CHECKED_IN]);

            $folio = $this->folios->openFor($reservation);

            if ($taxRate) {
                $this->folios->post(
                    $folio,
                    'charge',
                    'room',
                    'Kamar '.$room->number.' — '.$nights.' malam × Rp '.number_format((float) $reservation->rate_per_night, 0, ',', '.'),
                    $roomCharge,
                    $actor,
                );

                // Service charge dicatat terpisah dari sewa kamar. Nominal nol tidak dicatat,
                // karena folio menolak nominal nol.
                $serviceCharge = $this->tax->calculate($roomCharge, $serviceRate);
                if ((float) $serviceCharge > 0) {
                    $this->folios->post(
                        $folio,
                        'charge',
                        'service',
                        'Service charge '.$serviceRate->rate_percent.'% atas sewa kamar',
                        $serviceCharge,
                        $actor,
                    );
                }

                // PBJT dihitung dari sewa kamar ditambah service charge.
                $roomTaxBase = number_format((float) $roomCharge + (float) $serviceCharge, 2, '.', '');
                $roomTax = $this->tax->calculate($roomTaxBase, $taxRate);

                if ((float) $roomTax > 0) {
                    $this->folios->post(
                        $folio,
                        'charge',
                        TaxCategory::HOTEL,
                        'PBJT Jasa Perhotelan '.$taxRate->rate_percent.'% atas sewa kamar dan service charge',
                        $roomTax,
                        $actor,
                    );
                }
            }

            if ((float) $reservation->deposit_amount > 0) {
                $this->folios->post(
                    $folio,
                    'deposit',
                    'deposit',
                    'Deposit saat check-in',
                    (string) $reservation->deposit_amount,
                    $actor,
                    'cash',
                );
            }

            $this->audit->log('frontoffice.checked_in', $reservation, ['room' => $room->number]);

            return $reservation->refresh();
        });
    }
}
