<?php

namespace App\Services\Folio;

use App\Exceptions\BusinessRuleException;
use App\Models\DailyClosing;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Models\RoomNightCharge;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Accounting\Money;
use App\Services\Tax\TaxService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Membukukan sewa kamar beserta service charge dan PBJT ke folio, satu malam demi satu malam.
 * Dipakai oleh night audit, check-out, dan pindah kamar. Malam yang sudah dibukukan dicatat di
 * room_night_charges, sehingga tidak pernah ditagih dua kali.
 */
class RoomChargeService
{
    public function __construct(
        private readonly FolioService $folios,
        private readonly TaxService $tax,
    ) {}

    /**
     * Membukukan setiap malam yang belum dibukukan sampai tanggal tertentu, paling jauh malam ini.
     *
     * @return int jumlah malam yang dibukukan
     */
    public function postDueNights(Reservation $reservation, string $through, User $actor): int
    {
        return DB::transaction(function () use ($reservation, $through, $actor): int {
            $reservation = Reservation::query()->with('room')->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== Reservation::CHECKED_IN) {
                throw new BusinessRuleException('Sewa kamar hanya dibukukan untuk tamu yang sedang menginap. Status saat ini: '.$reservation->statusLabel().'.');
            }

            $nights = $this->dueNights($reservation, $through);
            foreach ($nights as $night) {
                $this->postNight($reservation, $night, $actor);
            }

            return count($nights);
        });
    }

    /**
     * Malam yang harus sudah dibayar bila tamu keluar hari ini: semua malam sampai kemarin, minimal satu malam.
     * Tamu yang masuk dan keluar pada hari yang sama tetap membayar malam pertama.
     */
    public function departureThrough(Reservation $reservation): string
    {
        return max(
            Carbon::yesterday('Asia/Jakarta')->toDateString(),
            $reservation->check_in_date->toDateString(),
        );
    }

    /**
     * Malam yang belum dibukukan. Tanpa batas, seluruh sisa malam yang dipesan dikembalikan.
     *
     * @return list<string> tanggal Y-m-d
     */
    public function unpostedNights(Reservation $reservation, ?string $through = null): array
    {
        $posted = $reservation->nightCharges()->pluck('night')->map(fn ($night): string => $night->toDateString())->all();
        $checkOut = $reservation->check_out_date->toDateString();
        $nights = [];

        for ($night = $reservation->check_in_date->copy(); $night->toDateString() < $checkOut; $night = $night->copy()->addDay()) {
            $day = $night->toDateString();
            if ($through !== null && $day > $through) {
                break;
            }
            if (! in_array($day, $posted, true)) {
                $nights[] = $day;
            }
        }

        return $nights;
    }

    /**
     * Perkiraan tagihan untuk daftar malam, dalam sen, termasuk service charge dan PBJT.
     *
     * @param  list<string>  $nights
     */
    public function estimateCents(Reservation $reservation, array $nights): int
    {
        if (Money::toCents((string) $reservation->rate_per_night) <= 0) {
            return 0;
        }

        return array_sum(array_map(
            fn (string $night): int => array_sum(array_map(Money::toCents(...), $this->amounts((string) $reservation->rate_per_night, ...$this->rates($night)))),
            $nights,
        ));
    }

    /**
     * Tarif service charge dan PBJT wajib sudah dikonfigurasi untuk tanggal itu. Tanpa keduanya transaksi
     * ditolak, agar biaya tidak dibukukan dengan angka yang belum ditetapkan.
     *
     * @return array{TaxRate, TaxRate} service charge dan PBJT perhotelan
     */
    public function rates(string $night): array
    {
        $date = $this->hotelDate($night);

        return [
            $this->tax->requireRate(TaxCategory::SERVICE_CHARGE, config('hms.tax_region'), $date),
            $this->tax->requireRate(TaxCategory::HOTEL, config('hms.tax_region'), $date),
        ];
    }

    /** @return list<string> */
    private function dueNights(Reservation $reservation, string $through): array
    {
        return $this->unpostedNights($reservation, min($through, Carbon::now('Asia/Jakarta')->toDateString()));
    }

    private function postNight(Reservation $reservation, string $night, User $actor): void
    {
        $entry = null;

        if (Money::toCents((string) $reservation->rate_per_night) > 0) {
            [$serviceRate, $taxRate] = $this->rates($night);
            [$room, $service, $tax] = $this->amounts((string) $reservation->rate_per_night, $serviceRate, $taxRate);
            $label = 'malam '.$this->hotelDate($night)->format('d-m-Y');

            $entry = $this->charge($reservation, 'room', 'Kamar '.$reservation->room?->number.' — '.$label, $room, $night, $actor);
            $this->charge($reservation, 'service', 'Service charge '.$serviceRate->rate_percent.'% atas sewa '.$label, $service, $night, $actor);
            $this->charge($reservation, TaxCategory::HOTEL, 'PBJT Jasa Perhotelan '.$taxRate->rate_percent.'% atas sewa dan service charge '.$label, $tax, $night, $actor);
        }

        RoomNightCharge::create([
            'reservation_id' => $reservation->id,
            'night' => $night,
            'folio_entry_id' => $entry?->id,
            'created_at' => now(),
        ]);
    }

    /** Nominal nol tidak dicatat, karena folio menolak nominal nol. */
    private function charge(Reservation $reservation, string $category, string $description, string $amount, string $night, User $actor): ?FolioEntry
    {
        if (Money::toCents($amount) <= 0) {
            return null;
        }

        return $this->folios->post(
            $this->folios->openFor($reservation),
            'charge',
            $category,
            $description,
            $amount,
            $actor,
            entryDate: $this->journalDate($night),
        );
    }

    /**
     * PBJT dihitung dari sewa kamar ditambah service charge.
     *
     * @return array{string, string, string} sewa, service charge, dan PBJT
     */
    private function amounts(string $ratePerNight, TaxRate $serviceRate, TaxRate $taxRate): array
    {
        $room = Money::fromCents(Money::toCents($ratePerNight));
        $service = $this->tax->calculate($room, $serviceRate);
        $tax = $this->tax->calculate(Money::fromCents(Money::toCents($room) + Money::toCents($service)), $taxRate);

        return [$room, $service, $tax];
    }

    /** Pendapatan diakui pada tanggal malamnya. Malam pada hari yang sudah ditutup dijurnal hari ini. */
    private function journalDate(string $night): ?string
    {
        $lastClosed = DailyClosing::lastClosedDate();

        return $lastClosed !== null && $night <= $lastClosed ? null : $night;
    }

    private function hotelDate(string $date): CarbonInterface
    {
        return Carbon::parse($date, 'Asia/Jakarta')->startOfDay();
    }
}
