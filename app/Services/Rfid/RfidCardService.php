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
use Illuminate\Support\Facades\DB;

/**
 * Alur penerbitan dan pencabutan kartu RFID.
 *
 * Penerbitan memakai tiga tahap yang sengaja dipisah:
 *  1. Catat permintaan sebagai 'pending' (committed sebelum perangkat dipanggil).
 *  2. Panggil encoder. Ini operasi perangkat, tidak bisa masuk transaksi database.
 *  3. Hanya jika encoder mengonfirmasi keberhasilan, buat kartu aktif dan tandai sukses.
 *
 * Jika proses berhenti setelah tahap 2 tetapi sebelum tahap 3, permintaan tetap
 * 'pending' dan tidak pernah dianggap berhasil. Staf harus memverifikasi kartu
 * fisik lalu menindaklanjuti secara manual (lihat dokumentasi RFID).
 */
class RfidCardService
{
    public function __construct(
        private readonly HardwareManager $hardware,
        private readonly AuditLogger $audit,
    ) {
    }

    public function issue(
        Reservation $reservation,
        HardwareDevice $encoder,
        User $actor,
        string $idempotencyKey,
        bool $simulateFailure = false,
    ): RfidCardIssuance {
        // Kunci idempotensi yang sama tidak boleh mengodekan ulang kartu.
        $existing = RfidCardIssuance::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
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

        $issuance = RfidCardIssuance::create([
            'reservation_id' => $reservation->id,
            'room_id' => $room->id,
            'device_id' => $encoder->id,
            'action' => 'issue',
            'status' => RfidCardIssuance::PENDING,
            'idempotency_key' => $idempotencyKey,
            'is_simulation' => $encoder->isSimulation(),
            'performed_by' => $actor->id,
        ]);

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

        return DB::transaction(function () use ($issuance, $reservation, $room, $result, $validFrom, $validUntil, $actor, $encoder) {
            $card = RfidCard::create([
                'reference_hash' => hash('sha256', $result->cardReference),
                'reference_encrypted' => $result->cardReference,
                'reference_masked' => '****'.substr($result->cardReference, -4),
                'status' => RfidCard::ACTIVE,
                'reservation_id' => $reservation->id,
                'room_id' => $room->id,
                'access_profile' => 'guest_room',
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'is_simulation' => $result->isSimulation,
                'issued_by' => $actor->id,
            ]);

            $issuance->update([
                'rfid_card_id' => $card->id,
                'status' => RfidCardIssuance::SUCCESS,
                'failure_reason' => null,
                'is_simulation' => $result->isSimulation,
            ]);

            $this->audit->log('rfid.card_issued', $card, [
                'room' => $room->number,
                'device' => $encoder->name,
                'is_simulation' => $result->isSimulation,
                'valid_until' => $validUntil->toIso8601String(),
            ]);

            return $issuance->refresh();
        });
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

        $existing = HardwareCommand::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $card->refresh();
        }

        $command = HardwareCommand::create([
            'device_id' => $lockDevice?->id,
            'idempotency_key' => $idempotencyKey,
            'command_type' => 'revoke_card',
            'payload' => ['card' => $card->reference_masked, 'room_id' => $card->room_id],
            'status' => HardwareCommand::PENDING,
            'is_simulation' => $lockDevice?->isSimulation() ?? true,
            'requested_by' => $actor->id,
        ]);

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

        return [$validFrom, $validUntil];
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
