<?php

namespace App\Services\Reservations;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Rfid\RfidCardService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    /** Kode SQLSTATE PostgreSQL untuk pelanggaran exclusion constraint. */
    private const EXCLUSION_VIOLATION = '23P01';

    /** Batas diskon kamar. Dijaga juga oleh CHECK constraint di basis data. */
    public const MAX_DISCOUNT_PERCENT = 50;

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly AuditLogger $audit,
        private readonly SeasonalRateService $seasonalRates,
        private readonly RfidCardService $cards,
    ) {}

    /**
     * Membuat reservasi. Jika room_id tidak diisi, sistem memilih kamar kosong
     * pertama dari tipe yang diminta.
     *
     * Dua lapis pengamanan dipakai:
     *  1. Kamar dikunci dengan lockForUpdate sehingga pemesanan bersamaan untuk
     *     kamar yang sama berjalan berurutan.
     *  2. Exclusion constraint di PostgreSQL tetap menolak tumpang tindih walaupun
     *     lapisan aplikasi terlewati.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Reservation
    {
        $checkIn = Carbon::parse($data['check_in_date'], 'Asia/Jakarta')->startOfDay();
        $checkOut = Carbon::parse($data['check_out_date'], 'Asia/Jakarta')->startOfDay();

        if ($checkOut->lessThanOrEqualTo($checkIn)) {
            throw new BusinessRuleException('Tanggal check-out harus setelah tanggal check-in.');
        }

        return DB::transaction(function () use ($data, $actor, $checkIn, $checkOut) {
            $room = $this->resolveRoom($data, $checkIn, $checkOut);
            $discountPercent = $this->resolveDiscountPercent($data, $actor);
            $ratePerNight = $this->resolveRatePerNight($data, $room, $checkIn, $checkOut, $actor, $discountPercent);

            try {
                $reservation = Reservation::create([
                    'code' => Reservation::generateCode(),
                    'guest_id' => $data['guest_id'],
                    'room_type_id' => $room->room_type_id,
                    'room_id' => $room->id,
                    'check_in_date' => $checkIn->toDateString(),
                    'check_out_date' => $checkOut->toDateString(),
                    'adults' => $data['adults'] ?? 1,
                    'children' => $data['children'] ?? 0,
                    'status' => Reservation::CONFIRMED,
                    'source' => $data['source'] ?? 'direct',
                    'rate_per_night' => $ratePerNight,
                    'discount_percent' => $discountPercent,
                    'deposit_amount' => $data['deposit_amount'] ?? 0,
                    'group_code' => $data['group_code'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actor->id,
                ]);
            } catch (QueryException $e) {
                if (($e->errorInfo[0] ?? null) === self::EXCLUSION_VIOLATION) {
                    throw new BusinessRuleException(
                        'Kamar '.$room->number.' sudah dipesan pada rentang tanggal tersebut.'
                    );
                }

                throw $e;
            }

            $this->audit->log('reservation.created', $reservation, [
                'room' => $room->number,
                'check_in' => $reservation->check_in_date->toDateString(),
                'check_out' => $reservation->check_out_date->toDateString(),
            ]);

            return $reservation;
        });
    }

    /**
     * Tarif dari kalender musiman dipakai bila tersedia. Tarif yang diketik petugas hanya
     * diterima jika sama dengan kalender, atau jika pengguna memiliki izin rates.manage.
     * Menginap yang melewati lebih dari satu tarif harus dipisah atau diberi tarif manual oleh Hotel Manager.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveRatePerNight(
        array $data,
        Room $room,
        Carbon $checkIn,
        Carbon $checkOut,
        User $actor,
        string $discountPercent,
    ): string {
        $nightlyRates = $this->seasonalRates->nightlyRates($room->roomType, $checkIn, $checkOut);
        $calendarRate = $this->seasonalRates->uniformRate($nightlyRates);
        $requestedRate = isset($data['rate_per_night'])
            ? number_format((float) $data['rate_per_night'], 2, '.', '')
            : null;

        if ($requestedRate !== null && $discountPercent !== '0.00') {
            throw new BusinessRuleException('Tarif manual dan diskon tidak dapat dipakai bersamaan. Pilih salah satu.');
        }

        if ($requestedRate !== null && $requestedRate !== $calendarRate) {
            if (! $actor->can('rates.manage')) {
                throw new BusinessRuleException(
                    'Tarif kamar hanya dapat diubah oleh Hotel Manager. Kosongkan kolom tarif agar memakai kalender tarif.'
                );
            }

            return $requestedRate;
        }

        if ($calendarRate === null) {
            throw new BusinessRuleException(
                'Tarif menginap berbeda antar malam karena melewati periode musiman. Pisahkan reservasi per periode, atau minta Hotel Manager menetapkan tarif manual.'
            );
        }

        if ($discountPercent === '0.00') {
            return $calendarRate;
        }

        $discounted = round((float) $calendarRate * (100 - (float) $discountPercent) / 100, 2);

        return number_format($discounted, 2, '.', '');
    }

    /**
     * Diskon hanya dapat diberikan oleh pemegang izin rates.manage, dengan batas maksimal 50 persen.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveDiscountPercent(array $data, User $actor): string
    {
        $percent = number_format((float) ($data['discount_percent'] ?? 0), 2, '.', '');

        if ($percent === '0.00') {
            return $percent;
        }

        if (! $actor->can('rates.manage')) {
            throw new BusinessRuleException('Diskon kamar hanya dapat diberikan oleh Hotel Manager.');
        }

        if ((float) $percent > self::MAX_DISCOUNT_PERCENT) {
            throw new BusinessRuleException('Diskon kamar maksimal '.self::MAX_DISCOUNT_PERCENT.' persen.');
        }

        return $percent;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveRoom(array $data, Carbon $checkIn, Carbon $checkOut): Room
    {
        if (! empty($data['room_id'])) {
            $room = Room::query()->with('roomType')->lockForUpdate()->findOrFail($data['room_id']);

            if (! $room->is_active || in_array($room->status, [Room::OUT_OF_ORDER, Room::OUT_OF_SERVICE], true)) {
                throw new BusinessRuleException('Kamar '.$room->number.' tidak dapat dijual.');
            }

            $isFree = $this->availability
                ->availableRoomsQuery($checkIn, $checkOut)
                ->whereKey($room->id)
                ->exists();

            if (! $isFree) {
                throw new BusinessRuleException('Kamar '.$room->number.' sudah dipesan pada rentang tanggal tersebut.');
            }

            return $room;
        }

        $roomTypeId = $data['room_type_id'] ?? null;
        $candidate = $this->availability
            ->availableRoomsQuery($checkIn, $checkOut, $roomTypeId)
            ->with('roomType')
            ->orderBy('number')
            ->lockForUpdate()
            ->first();

        if (! $candidate) {
            throw new BusinessRuleException('Tidak ada kamar kosong untuk tipe dan tanggal yang dipilih.');
        }

        return $candidate;
    }

    public function cancel(Reservation $reservation, User $actor, string $reason): Reservation
    {
        return DB::transaction(function () use ($reservation, $reason) {
            $this->lockAndRefresh($reservation);

            if (! in_array($reservation->status, Reservation::BLOCKING_STATUSES, true)) {
                throw new BusinessRuleException('Reservasi dengan status '.$reservation->statusLabel().' tidak dapat dibatalkan.');
            }

            if ($reservation->status === Reservation::CHECKED_IN) {
                throw new BusinessRuleException('Tamu sudah check-in. Gunakan proses check-out, bukan pembatalan.');
            }

            $reservation->update([
                'status' => Reservation::CANCELLED,
                'notes' => trim(($reservation->notes ? $reservation->notes."\n" : '').'Dibatalkan: '.$reason),
            ]);

            $this->cards->expireActiveCards(
                $reservation,
                'Reservasi dibatalkan. Prosedur pencabutan fisik mengikuti vendor kunci.',
                'rfid.card_expired_on_cancellation',
            );

            $this->audit->log('reservation.cancelled', $reservation, ['reason' => $reason]);

            return $reservation;
        });
    }

    /**
     * Menandai reservasi yang tidak datang setelah tanggal masuk lewat. Status ini tidak menahan
     * kamar, sehingga kamar kembali tersedia. Rekaan awal: tidak ada biaya yang dibebankan.
     */
    public function markNoShow(Reservation $reservation): Reservation
    {
        return DB::transaction(function () use ($reservation) {
            $this->lockAndRefresh($reservation);

            if ($reservation->status !== Reservation::CONFIRMED) {
                throw new BusinessRuleException('Hanya reservasi terkonfirmasi yang dapat ditandai tidak datang.');
            }

            if ($reservation->check_in_date->toDateString() >= Carbon::now('Asia/Jakarta')->toDateString()) {
                throw new BusinessRuleException('Reservasi belum melewati tanggal masuk dan belum dapat ditandai tidak datang.');
            }

            $reservation->update([
                'status' => Reservation::NO_SHOW,
                'notes' => trim(($reservation->notes ? $reservation->notes."\n" : '').'Tidak datang sampai tanggal masuk berakhir.'),
            ]);

            $this->cards->expireActiveCards(
                $reservation,
                'Tamu tidak datang. Prosedur pencabutan fisik mengikuti vendor kunci.',
                'rfid.card_expired_on_no_show',
            );

            $this->audit->log('reservation.no_show', $reservation);

            return $reservation;
        });
    }

    /** Status dibaca ulang setelah baris dikunci, agar tidak mendahului check-in yang bersamaan. */
    private function lockAndRefresh(Reservation $reservation): void
    {
        Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
        $reservation->refresh();
    }
}
