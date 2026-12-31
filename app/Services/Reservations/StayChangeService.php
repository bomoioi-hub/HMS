<?php

namespace App\Services\Reservations;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Folio\FolioService;
use App\Services\Folio\RoomChargeService;
use App\Services\Housekeeping\RoomStatusService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Perubahan pada reservasi yang sudah ada: ubah tanggal, perpanjang menginap, dan pindah kamar.
 *
 * Tarif per malam yang sudah disepakati tidak pernah berubah di sini. Malam tambahan yang tarif
 * kalendernya berbeda hanya dapat memakai tarif reservasi jika disetujui pemegang izin rates.manage.
 */
class StayChangeService
{
    /** Kode SQLSTATE PostgreSQL untuk pelanggaran exclusion constraint. */
    private const EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly SeasonalRateService $seasonalRates,
        private readonly FolioService $folios,
        private readonly RoomChargeService $roomCharges,
        private readonly RoomStatusService $rooms,
        private readonly AuditLogger $audit,
    ) {}

    /** Mengubah tanggal reservasi yang belum check-in. Belum ada biaya yang dibukukan, sehingga folio tidak disentuh. */
    public function reschedule(Reservation $reservation, string $checkInDate, string $checkOutDate, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $checkInDate, $checkOutDate, $actor) {
            $reservation = $this->lock($reservation);

            if ($reservation->status !== Reservation::CONFIRMED) {
                throw new BusinessRuleException('Hanya reservasi terkonfirmasi yang tanggalnya dapat diubah. Status saat ini: '.$reservation->statusLabel().'.');
            }

            $checkIn = $this->hotelDate($checkInDate);
            $checkOut = $this->hotelDate($checkOutDate);
            $before = ['check_in' => $reservation->check_in_date->toDateString(), 'check_out' => $reservation->check_out_date->toDateString()];

            if ($checkOut->lessThanOrEqualTo($checkIn)) {
                throw new BusinessRuleException('Tanggal check-out harus setelah tanggal check-in.');
            }

            if ($checkIn->toDateString() < $this->today() && $checkIn->toDateString() !== $before['check_in']) {
                throw new BusinessRuleException('Tanggal check-in tidak boleh sebelum hari ini.');
            }

            if ($checkOut->toDateString() <= $this->today()) {
                throw new BusinessRuleException('Tanggal check-out harus setelah hari ini.');
            }

            $this->assertRateForNewNights($reservation, $checkIn, $checkOut, $actor);
            $this->saveOrFailOnOverlap($reservation, [
                'check_in_date' => $checkIn->toDateString(),
                'check_out_date' => $checkOut->toDateString(),
            ]);

            $this->audit->log('reservation.rescheduled', $reservation, [
                'from' => $before,
                'to' => ['check_in' => $checkIn->toDateString(), 'check_out' => $checkOut->toDateString()],
            ]);

            return $reservation;
        });
    }

    /** Memperpanjang tamu yang sedang menginap dan membebankan malam tambahan ke folio. */
    public function extend(Reservation $reservation, string $checkOutDate, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $checkOutDate, $actor) {
            $reservation = $this->lock($reservation);

            if ($reservation->status !== Reservation::CHECKED_IN) {
                throw new BusinessRuleException('Hanya tamu yang sedang menginap yang dapat diperpanjang. Status saat ini: '.$reservation->statusLabel().'.');
            }

            $previous = $this->hotelDate($reservation->check_out_date->toDateString());
            $checkOut = $this->hotelDate($checkOutDate);

            if ($checkOut->lessThanOrEqualTo($previous)) {
                throw new BusinessRuleException('Tanggal check-out baru harus setelah '.$previous->format('d-m-Y').'.');
            }

            if ($checkOut->toDateString() < $this->today()) {
                throw new BusinessRuleException('Tanggal check-out baru tidak boleh sebelum hari ini.');
            }

            $checkIn = $this->hotelDate($reservation->check_in_date->toDateString());
            $this->assertRateForNewNights($reservation, $checkIn, $checkOut, $actor);
            $this->saveOrFailOnOverlap($reservation, ['check_out_date' => $checkOut->toDateString()]);

            $nights = (int) $previous->diffInDays($checkOut);
            $this->roomCharges->post(
                $this->folios->openFor($reservation),
                'Perpanjangan kamar '.$reservation->room->number,
                $nights,
                (string) $reservation->rate_per_night,
                $actor,
            );

            $this->audit->log('reservation.extended', $reservation, [
                'from' => $previous->toDateString(),
                'to' => $checkOut->toDateString(),
                'nights' => $nights,
            ]);

            return $reservation;
        });
    }

    /**
     * Memindahkan reservasi ke kamar lain dengan tarif yang tetap. Untuk tamu yang sedang menginap,
     * kamar lama menjadi Kosong Kotor dan kamar baru menjadi Terisi.
     */
    public function moveRoom(Reservation $reservation, int $roomId, string $reason, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $roomId, $reason, $actor) {
            $reservation = $this->lock($reservation);
            $this->assertMovable($reservation, $actor);

            if ($reservation->room_id === $roomId) {
                throw new BusinessRuleException('Tamu sudah berada di kamar tersebut.');
            }

            // Kedua kamar dikunci menurut urutan id, agar dua pemindahan silang tidak saling menunggu.
            $rooms = Room::query()->whereKey([$reservation->room_id, $roomId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $rooms->get($reservation->room_id);
            $to = $rooms->get($roomId) ?? throw new BusinessRuleException('Kamar tujuan tidak ditemukan.');

            if (! $this->candidateRoomsQuery($reservation)->whereKey($to->id)->exists()) {
                throw new BusinessRuleException('Kamar '.$to->number.' tidak tersedia ('.$to->statusLabel().') untuk sisa masa menginap.');
            }

            if ($to->room_type_id !== $reservation->room_type_id && ! $actor->can('rates.manage')) {
                throw new BusinessRuleException('Pindah ke tipe kamar lain dengan tarif yang sama hanya dapat disetujui Hotel Manager.');
            }

            $this->saveOrFailOnOverlap($reservation, ['room_id' => $to->id, 'room_type_id' => $to->room_type_id]);

            if ($reservation->status === Reservation::CHECKED_IN) {
                $note = 'Pindah kamar '.$reservation->code.': '.$reason;

                // Kamar yang rusak saat dihuni tetap berstatus Rusak sampai supervisor memutuskan.
                if ($from?->status === Room::OCCUPIED) {
                    $this->rooms->transition($from, Room::VACANT_DIRTY, $actor, $note);
                }
                $this->rooms->transition($to, Room::OCCUPIED, $actor, $note);
            }

            $this->audit->log('reservation.room_moved', $reservation, [
                'from' => $from?->number,
                'to' => $to->number,
                'reason' => $reason,
            ]);

            return $reservation->refresh();
        });
    }

    /**
     * Kamar yang dapat dipilih sebagai tujuan pindah. Tipe lain hanya ditampilkan bagi pemegang izin rates.manage.
     *
     * @return Collection<int, Room>
     */
    public function candidateRooms(Reservation $reservation, User $actor): Collection
    {
        return $this->candidateRoomsQuery($reservation)
            ->when(! $actor->can('rates.manage'), fn ($query) => $query->where('room_type_id', $reservation->room_type_id))
            ->with('roomType')
            ->orderBy('number')
            ->get();
    }

    /** @return list<int> */
    public function activeCardIds(Reservation $reservation): array
    {
        return $reservation->rfidCards()->where('status', RfidCard::ACTIVE)->pluck('id')->all();
    }

    private function candidateRoomsQuery(Reservation $reservation)
    {
        $checkIn = $this->hotelDate($reservation->check_in_date->toDateString());
        $checkOut = $this->hotelDate($reservation->check_out_date->toDateString());

        return $this->availability->availableRoomsQuery($checkIn, $checkOut)
            // Tamu yang sudah menginap pindah saat itu juga, sehingga kamar tujuan harus siap huni.
            ->when(
                $reservation->status === Reservation::CHECKED_IN,
                fn ($query) => $query->whereIn('status', [Room::VACANT_CLEAN, Room::RESERVED]),
            );
    }

    private function assertMovable(Reservation $reservation, User $actor): void
    {
        if (! in_array($reservation->status, Reservation::BLOCKING_STATUSES, true)) {
            throw new BusinessRuleException('Reservasi dengan status '.$reservation->statusLabel().' tidak dapat dipindahkan.');
        }

        if ($reservation->status === Reservation::CHECKED_IN) {
            if (! $actor->can('frontoffice.checkin')) {
                throw new BusinessRuleException('Memindahkan tamu yang sedang menginap hanya dapat dilakukan petugas front office.');
            }

            if ($reservation->check_out_date->toDateString() <= $this->today()) {
                throw new BusinessRuleException('Masa menginap berakhir hari ini atau sudah lewat. Perpanjang menginap terlebih dahulu.');
            }
        }
    }

    /** Hanya malam yang belum termasuk dalam reservasi yang diperiksa, karena malam lama sudah disepakati tarifnya. */
    private function assertRateForNewNights(Reservation $reservation, Carbon $checkIn, Carbon $checkOut, User $actor): void
    {
        $oldIn = $reservation->check_in_date->toDateString();
        $oldOut = $reservation->check_out_date->toDateString();
        $agreed = (string) $reservation->rate_per_night;

        foreach ($this->seasonalRates->nightlyRates($reservation->roomType, $checkIn, $checkOut) as $night => $calendarRate) {
            if ($night >= $oldIn && $night < $oldOut) {
                continue;
            }

            $rate = $this->seasonalRates->discounted($calendarRate, (string) $reservation->discount_percent);

            if ($rate !== $agreed && ! $actor->can('rates.manage')) {
                throw new BusinessRuleException(sprintf(
                    'Tarif malam %s adalah Rp %s, berbeda dari tarif reservasi Rp %s. Minta Hotel Manager menyetujui perubahan ini, atau buat reservasi baru untuk malam tersebut.',
                    Carbon::parse($night)->format('d-m-Y'),
                    number_format((float) $rate, 0, ',', '.'),
                    number_format((float) $agreed, 0, ',', '.'),
                ));
            }
        }
    }

    /**
     * Constraint PostgreSQL adalah penentu akhir bentrok kamar, termasuk untuk perubahan yang bersamaan.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveOrFailOnOverlap(Reservation $reservation, array $changes): void
    {
        try {
            $reservation->update($changes);
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === self::EXCLUSION_VIOLATION) {
                throw new BusinessRuleException('Kamar sudah dipesan reservasi lain pada tanggal tersebut. Pilih tanggal lain atau pindahkan kamar terlebih dahulu.');
            }

            throw $e;
        }
    }

    private function lock(Reservation $reservation): Reservation
    {
        return Reservation::query()->with(['room', 'roomType'])->lockForUpdate()->findOrFail($reservation->id);
    }

    private function hotelDate(string $date): Carbon
    {
        return Carbon::parse($date, 'Asia/Jakarta')->startOfDay();
    }

    private function today(): string
    {
        return Carbon::now('Asia/Jakarta')->toDateString();
    }
}
