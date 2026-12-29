<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\LostItem;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Services\Housekeeping\RoomIssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class HousekeepingIssueTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    public function test_masalah_kamar_dicatat_lalu_ditutup_supervisor(): void
    {
        $this->seedRolesAndPermissions();
        $reporter = $this->makeUserWithRole('Housekeeping Staff');
        $supervisor = $this->makeUserWithRole('Housekeeping Manager');
        $room = $this->makeRoom($this->makeRoomType('STD'), '301', Room::VACANT_CLEAN);

        $issues = app(RoomIssueService::class);
        $issue = $issues->reportIssue($room, RoomIssue::TYPE_MAINTENANCE, 'Kran wastafel bocor', $reporter);
        $this->assertSame(RoomIssue::STATUS_OPEN, $issue->status);

        $issues->resolveIssue($issue, $supervisor, 'Kran diganti');
        $this->assertSame(RoomIssue::STATUS_RESOLVED, $issue->refresh()->status);

        $this->expectException(BusinessRuleException::class);
        $issues->resolveIssue($issue, $supervisor, null);
    }

    public function test_barang_temuan_hanya_diserahkan_supervisor_sekali(): void
    {
        $this->seedRolesAndPermissions();
        $finder = $this->makeUserWithRole('Housekeeping Staff');
        $supervisor = $this->makeUserWithRole('Housekeeping Manager');
        $issues = app(RoomIssueService::class);

        $item = $issues->registerLostItem(null, 'Kacamata hitam', 'Lemari lobi', $finder);

        try {
            $issues->releaseLostItem($item, 'Tamu', $finder);
            $this->fail('Staf biasa tidak boleh menyerahkan barang temuan.');
        } catch (BusinessRuleException) {
        }

        $issues->releaseLostItem($item, 'Budi', $supervisor);
        $this->assertSame(LostItem::STATUS_RELEASED, $item->refresh()->status);

        $this->expectException(BusinessRuleException::class);
        $issues->releaseLostItem($item, 'Budi', $supervisor);
    }
}
