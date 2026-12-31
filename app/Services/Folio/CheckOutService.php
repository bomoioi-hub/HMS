<?php

namespace App\Services\Folio;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Folio;
use App\Models\JournalEntry;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Audit\AuditLogger;
use App\Services\Housekeeping\RoomStatusService;
use App\Services\Rfid\RfidCardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckOutService
{
    public function __construct(
        private readonly FolioService $folios,
        private readonly RoomStatusService $rooms,
        private readonly AuditLogger $audit,
        private readonly JournalService $journal,
        private readonly RfidCardService $cards,
        private readonly RoomChargeService $roomCharges,
    ) {}

    /**
     * Malam yang belum dibukukan ditagihkan lebih dulu, lalu check-out hanya berhasil jika saldo folio nol. Setelah itu kamar menjadi Kosong Kotor
     * untuk housekeeping, dan kartu aktif tamu ditandai kedaluwarsa.
     *
     * Catatan: penandaan kartu di basis data tidak sama dengan penonaktifan kunci fisik.
     * Pada sistem kunci yang tidak mendukung pencabutan jarak jauh, prosedur vendor tetap harus dijalankan.
     */
    public function checkOut(Reservation $reservation, User $actor): Reservation
    {
        // Disimpan terpisah dari transaksi check-out, agar tagihannya tetap tercatat dan terlihat bila saldo belum nol.
        if ($reservation->refresh()->status === Reservation::CHECKED_IN) {
            $this->roomCharges->postDueNights($reservation, $this->roomCharges->departureThrough($reservation), $actor);
        }

        return DB::transaction(function () use ($reservation, $actor) {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== Reservation::CHECKED_IN) {
                throw new BusinessRuleException('Hanya tamu yang sudah check-in yang dapat check-out. Status saat ini: '.$reservation->statusLabel().'.');
            }

            $folio = Folio::where('reservation_id', $reservation->id)->lockForUpdate()->firstOrFail();

            $balance = $folio->balance();
            // Toleransi setengah sen untuk membandingkan angka desimal sebagai float.
            if (abs((float) $balance) >= 0.005) {
                $label = (float) $balance > 0 ? 'Tagihan belum lunas' : 'Terdapat kelebihan bayar';
                throw new BusinessRuleException(
                    $label.': Rp '.number_format((float) $balance, 0, ',', '.').'. Selesaikan pembayaran atau pengembalian dana sebelum check-out.'
                );
            }

            // Deposit yang masih ditahan diterapkan ke tagihan: kewajiban kepada tamu berkurang,
            // dan piutang tamu berkurang sebesar jumlah yang sama.
            $heldCents = $this->folios->heldDepositCents($folio);
            if ($heldCents > 0) {
                $this->journal->record(
                    'Penerapan deposit ke tagihan '.$reservation->code,
                    [
                        ['account_id' => $this->journal->accountId(Account::DEPOSIT_LIABILITY), 'debit' => Money::fromCents($heldCents), 'credit' => '0.00'],
                        ['account_id' => $this->journal->accountId(Account::GUEST_RECEIVABLE), 'debit' => '0.00', 'credit' => Money::fromCents($heldCents)],
                    ],
                    JournalEntry::SOURCE_DEPOSIT_SETTLEMENT,
                    $folio->id,
                    $actor,
                );
            }

            $room = Room::query()->lockForUpdate()->findOrFail($reservation->room_id);
            if ($room->status !== Room::VACANT_DIRTY) {
                $this->rooms->transition($room, Room::VACANT_DIRTY, $actor, 'Check-out '.$reservation->code);
            }

            $expiredCards = $this->cards->expireActiveCards(
                $reservation,
                'Check-out tamu. Prosedur pencabutan fisik mengikuti vendor kunci.',
                'rfid.card_expired_on_checkout',
            );

            $reservation->update([
                'status' => Reservation::CHECKED_OUT,
                'actual_check_out_date' => Carbon::now('Asia/Jakarta')->toDateString(),
            ]);
            $folio->update(['status' => Folio::CLOSED, 'closed_at' => now()]);

            $this->audit->log('frontoffice.checked_out', $reservation, [
                'room' => $room->number,
                'cards_expired' => $expiredCards,
            ]);

            return $reservation->refresh();
        });
    }
}
