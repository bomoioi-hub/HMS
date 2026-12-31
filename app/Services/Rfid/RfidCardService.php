<?php

namespace App\Services\Rfid;

use App\Exceptions\BusinessRuleException;
use App\Models\HardwareCommand;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Hardware\DTO\EncodeCardRequest;
use App\Services\Hardware\DTO\RevokeCardRequest;
use App\Services\Hardware\Exceptions\HardwareException;
use App\Services\Hardware\HardwareManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alur penerbitan dan pencabutan kartu RFID.
 *
 * Penerbitan memakai tiga tahap yang sengaja dipisah:
 *  1. Catat permintaan sebagai 'pending' (committed sebelum perangkat dipanggil).
 *  2. Panggil encoder. Ini operasi perangkat, tidak bisa masuk transaksi database.
 *  3. Hanya jika encoder mengonfirmasi keberhasilan, buat kartu aktif dan tandai sukses.
 *
 * Referensi kartu dienkripsi dan disimpan pada permintaan segera setelah encoder
 * mengonfirmasi, sebelum tahap 3. Jika proses berhenti setelah itu, permintaan
 * dapat diselesaikan lewat reconcilePending() tanpa mengodekan ulang kartu. Jika
 * proses berhenti sebelum referensi tersimpan, permintaan tetap 'pending' tanpa
 * referensi, tidak pernah dianggap berhasil, dan staf harus memverifikasi kartu
 * fisik (lihat dokumentasi RFID).
 */
class RfidCardService
{
    private const RECONCILE_CHUNK_SIZE = 100;

    public function __construct(
        private readonly HardwareManager $hardware,
        private readonly AuditLogger $audit,
    ) {}

    public function issue(
        Reservation $reservation,
        HardwareDevice $encoder,
        User $actor,
        string $idempotencyKey,
        bool $simulateFailure = false,
    ): RfidCardIssuance {
        // Kunci idempotensi yang sama tidak boleh mengodekan ulang kartu. Jika encoder
        // sudah mengonfirmasi tetapi penerbitan belum selesai, hanya selesaikan.
        $existing = RfidCardIssuance::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            if ($existing->status === RfidCardIssuance::PENDING && $existing->card_reference_encrypted !== null) {
                return $this->completeConfirmedIssuance($existing);
            }

            return $existing;
        }

        if (! in_array($reservation->status, Reservation::BLOCKING_STATUSES, true) || ! $reservation->room_id) {
            throw new BusinessRuleException('Kartu hanya dapat diterbitkan untuk reservasi aktif yang sudah memiliki kamar.');
        }

        $room = $reservation->room()->firstOrFail();

        if (in_array($room->status, [Room::OUT_OF_ORDER, Room::OUT_OF_SERVICE], true)) {
            throw new BusinessRuleException('Kartu tidak dapat diterbitkan karena kamar '.$room->number.' sedang tidak dapat digunakan.');
        }

        if (! $encoder->is_active || $encoder->category !== 'rfid_encoder') {
            throw new BusinessRuleException('Perangkat yang dipilih bukan encoder RFID yang aktif.');
        }

        [$validFrom, $validUntil] = $this->validityWindow($reservation);

        // Pengiriman ganda yang bersamaan ditangani indeks unik, sehingga hanya satu yang mengodekan kartu.
        $issuance = RfidCardIssuance::createOrFirst(['idempotency_key' => $idempotencyKey], [
            'reservation_id' => $reservation->id,
            'room_id' => $room->id,
            'device_id' => $encoder->id,
            'action' => 'issue',
            'status' => RfidCardIssuance::PENDING,
            'is_simulation' => $encoder->isSimulation(),
            'performed_by' => $actor->id,
        ]);

        if (! $issuance->wasRecentlyCreated) {
            return $issuance;
        }

        try {
            $result = $this->hardware->encoder($encoder)->encodeCard(
                $encoder,
                new EncodeCardRequest(
                    idempotencyKey: $idempotencyKey,
                    roomNumber: $room->number,
                    validFrom: $validFrom,
                    validUntil: $validUntil,
                    accessProfile: 'guest_room',
                    simulateFailure: $simulateFailure,
                ),
            );
        } catch (HardwareException $e) {
            return $this->markFailed($issuance, $e->getMessage());
        }

        if (! $result->success || $result->cardReference === null) {
            return $this->markFailed($issuance, $result->message);
        }

        // Simpan referensi dahulu, di luar transaksi. Setelah titik ini kartu fisik
        // sudah tertulis dan referensinya aman untuk rekonsiliasi.
        $issuance->update([
            'card_reference_encrypted' => $result->cardReference,
            'is_simulation' => $result->isSimulation,
        ]);

        return $this->completeConfirmedIssuance($issuance);
    }

    /**
     * Menyelesaikan penerbitan yang sudah dikonfirmasi encoder: membuat kartu aktif dan
     * menandai permintaan sukses dalam satu transaksi. Baris dikunci dan statusnya diperiksa
     * ulang, sehingga pemanggilan ganda atau rekonsiliasi bersamaan tidak membuat dua kartu.
     *
     * @throws BusinessRuleException jika referensi belum tersimpan atau reservasi sudah tidak aktif.
     */
    public function completeConfirmedIssuance(RfidCardIssuance $issuance, bool $reconciled = false): RfidCardIssuance
    {
        return DB::transaction(function () use ($issuance, $reconciled) {
            $locked = RfidCardIssuance::whereKey($issuance->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== RfidCardIssuance::PENDING) {
                return $locked;
            }

            $reference = $locked->card_reference_encrypted;
            if ($reference === null) {
                throw new BusinessRuleException('Referensi kartu belum tercatat. Verifikasi kartu fisik secara manual.');
            }

            $reservation = Reservation::findOrFail($locked->reservation_id);
            if (! in_array($reservation->status, Reservation::BLOCKING_STATUSES, true)) {
                throw new BusinessRuleException('Reservasi sudah tidak aktif. Kartu fisik harus diverifikasi dan dimusnahkan secara manual.');
            }

            $room = Room::findOrFail($locked->room_id);
            [$validFrom, $validUntil] = $this->validityWindow($reservation);

            $card = RfidCard::create([
                'reference_hash' => hash('sha256', $reference),
                'reference_encrypted' => $reference,
                'reference_masked' => '****'.substr($reference, -4),
                'status' => RfidCard::ACTIVE,
                'reservation_id' => $reservation->id,
                'room_id' => $room->id,
                'access_profile' => 'guest_room',
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'is_simulation' => $locked->is_simulation,
                'issued_by' => $locked->performed_by,
            ]);

            $locked->update([
                'rfid_card_id' => $card->id,
                'status' => RfidCardIssuance::SUCCESS,
                'failure_reason' => null,
            ]);

            $this->audit->log('rfid.card_issued', $card, [
                'room' => $room->number,
                'device' => $locked->device?->name,
                'is_simulation' => $locked->is_simulation,
                'valid_until' => $validUntil->toIso8601String(),
                'reconciled' => $reconciled,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Menyelesaikan penerbitan 'pending' yang referensinya sudah tersimpan. Permintaan tanpa
     * referensi, atau yang reservasinya sudah tidak aktif, tidak disentuh dan dilaporkan
     * untuk verifikasi manual. Mode $dryRun hanya menghitung tanpa menulis.
     *
     * @return array{completed: list<int>, manual: list<int>}
     */
    public function reconcilePending(bool $dryRun = false): array
    {
        $completed = [];
        $manual = [];

        // Diproses per potongan agar memori tetap terbatas walaupun antrean pending panjang.
        RfidCardIssuance::where('status', RfidCardIssuance::PENDING)
            ->chunkById(self::RECONCILE_CHUNK_SIZE, function (Collection $chunk) use ($dryRun, &$completed, &$manual) {
                foreach ($chunk as $issuance) {
                    if ($issuance->card_reference_encrypted === null) {
                        $manual[] = $issuance->id;

                        continue;
                    }

                    if ($dryRun) {
                        $completed[] = $issuance->id;

                        continue;
                    }

                    try {
                        $this->completeConfirmedIssuance($issuance, reconciled: true);
                        $completed[] = $issuance->id;
                    } catch (BusinessRuleException) {
                        $manual[] = $issuance->id;
                    }
                }
            });

        return ['completed' => $completed, 'manual' => $manual];
    }

    /**
     * Mencabut kartu. Jika perangkat kunci tidak mendukung pencabutan jarak jauh,
     * kartu ditandai 'pending' agar staf menjalankan prosedur manual dari vendor.
     */
    public function revoke(
        RfidCard $card,
        ?HardwareDevice $lockDevice,
        User $actor,
        string $reason,
        string $idempotencyKey,
    ): RfidCard {
        if ($card->status !== RfidCard::ACTIVE) {
            throw new BusinessRuleException('Hanya kartu berstatus aktif yang dapat dicabut. Status saat ini: '.$card->statusLabel().'.');
        }

        // Kunci simulasi selalu melaporkan berhasil, padahal kartu fisik masih dapat membuka pintu.
        if (! $card->is_simulation && $lockDevice?->isSimulation()) {
            throw new BusinessRuleException('Kartu fisik tidak dapat dicabut dengan kunci simulasi.');
        }

        $command = HardwareCommand::createOrFirst(['idempotency_key' => $idempotencyKey], [
            'device_id' => $lockDevice?->id,
            'command_type' => 'revoke_card',
            'payload' => ['card' => $card->reference_masked, 'room_id' => $card->room_id],
            'status' => HardwareCommand::PENDING,
            'is_simulation' => $lockDevice?->isSimulation() ?? true,
            'requested_by' => $actor->id,
        ]);

        if (! $command->wasRecentlyCreated) {
            return $card->refresh();
        }

        $remoteSuccess = false;
        $message = 'Tidak ada perangkat kunci yang dipilih. Pencabutan harus dilakukan manual.';

        if ($lockDevice) {
            try {
                $lock = $this->hardware->lock($lockDevice);

                if ($lock->supportsRemoteRevocation()) {
                    $result = $lock->revokeCard($lockDevice, new RevokeCardRequest(
                        idempotencyKey: $idempotencyKey,
                        cardReference: $card->reference_encrypted,
                        roomNumber: $card->room?->number ?? '-',
                    ));
                    $remoteSuccess = $result->success;
                    $message = $result->message;
                } else {
                    $message = 'Perangkat tidak mendukung pencabutan jarak jauh. Ikuti prosedur manual vendor.';
                }
            } catch (HardwareException $e) {
                $message = $e->getMessage();
            }
        }

        $command->update([
            'status' => $remoteSuccess ? HardwareCommand::SUCCESS : HardwareCommand::FAILED,
            'result_message' => $message,
            'executed_at' => Carbon::now(),
        ]);

        return DB::transaction(function () use ($card, $remoteSuccess, $message, $reason, $actor) {
            $card->update([
                'status' => $remoteSuccess ? RfidCard::REVOKED : RfidCard::PENDING,
                'revoked_at' => $remoteSuccess ? Carbon::now() : null,
                'revoked_by' => $actor->id,
                'revocation_reason' => mb_substr($reason.' — '.$message, 0, 255),
            ]);

            $this->audit->log('rfid.card_revocation', $card, [
                'remote_success' => $remoteSuccess,
                'message' => $message,
                'reason' => $reason,
            ]);

            return $card->refresh();
        });
    }

    /**
     * Menandai kartu aktif milik reservasi sebagai kedaluwarsa. Penandaan ini hanya berlaku di basis data;
     * kunci fisik yang tidak mendukung pencabutan jarak jauh tetap memerlukan prosedur vendor.
     *
     * @param  list<int>|null  $onlyCardIds  batasi pada kartu tertentu, misalnya kartu lama setelah kartu pengganti terbit
     */
    public function expireActiveCards(Reservation $reservation, string $reason, string $auditAction, ?array $onlyCardIds = null): int
    {
        $cards = RfidCard::query()
            ->with('room')
            ->where('reservation_id', $reservation->id)
            ->where('status', RfidCard::ACTIVE)
            ->when($onlyCardIds !== null, fn ($query) => $query->whereKey($onlyCardIds))
            ->get();

        foreach ($cards as $card) {
            $card->update([
                'status' => RfidCard::EXPIRED,
                // Kartu yang belum mulai berlaku tetap memakai masa berlaku asal, sesuai CHECK constraint.
                'valid_until' => $card->valid_from?->isFuture() ? $card->valid_until : now(),
                'revocation_reason' => $reason,
            ]);

            $this->audit->log($auditAction, $card, ['room' => $card->room?->number]);
        }

        return $cards->count();
    }

    /**
     * Masa berlaku kartu mengikuti jam check-in dan check-out standar hotel.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function validityWindow(Reservation $reservation): array
    {
        $tz = config('hms.timezone');
        [$inH, $inM] = array_map('intval', explode(':', config('hms.check_in_time')));
        [$outH, $outM] = array_map('intval', explode(':', config('hms.check_out_time')));

        $validFrom = Carbon::parse($reservation->check_in_date->toDateString(), $tz)->setTime($inH, $inM);
        $validUntil = Carbon::parse($reservation->check_out_date->toDateString(), $tz)->setTime($outH, $outM);

        // Kolom timestamp menyimpan UTC, sedangkan Eloquent tidak mengonversi zona waktu saat menyimpan.
        return [$validFrom->utc(), $validUntil->utc()];
    }

    private function markFailed(RfidCardIssuance $issuance, string $reason): RfidCardIssuance
    {
        // Kartu TIDAK dibuat. Hanya catatan kegagalan yang disimpan.
        $issuance->update([
            'status' => RfidCardIssuance::FAILED,
            'failure_reason' => $reason,
        ]);

        $this->audit->log('rfid.card_encoding_failed', $issuance, ['reason' => $reason]);

        return $issuance->refresh();
    }
}
