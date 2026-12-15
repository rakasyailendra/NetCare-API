<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Notifikasi;
use App\Models\PaketInternet;
use App\Models\PengajuanPaket;
use App\Models\Tagihan;
use App\Models\Tiket;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WayconetEndToEndFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_full_teknisi_admin_attendance_reject_recheckin_and_instruction_flow(): void
    {
        Storage::fake('public');

        $teknisiUser = User::where('email', 'teknisi3@wayconet.id')->firstOrFail();
        $adminUser = User::where('email', 'admin@wayconet.id')->firstOrFail();

        // Clear today's seeded alpha record for teknisi3
        Absensi::where('id_teknisi', $teknisiUser->teknisi->id)
            ->whereDate('tanggal', Carbon::today())
            ->delete();

        // 1. Admin instructs teknisi to check-in
        Sanctum::actingAs($adminUser);
        $this->postJson('/api/notifications/instruct', [
            'id_user_tujuan' => $teknisiUser->id,
            'tipe' => 'instruksi',
            'judul' => 'Cek Absen Pagi',
            'pesan' => 'Mohon segera absen masuk di wilayah Gunung Anyar.',
            'route_tujuan' => 'absensi',
        ])->assertStatus(201);

        // 2. Teknisi receives instruction notification and marks it read
        Sanctum::actingAs($teknisiUser);
        $notifs = $this->getJson('/api/notifications')->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, $notifs->json('unread_count'));
        $this->patchJson('/api/notifications/read-all')->assertStatus(200);

        // 3. Teknisi checks in with selfie
        $checkin = $this->post('/api/attendance', [
            'latitude' => -7.3384,
            'longitude' => 112.7956,
            'is_mock_location' => 0,
            'tipe' => 'masuk',
            'foto' => UploadedFile::fake()->image('selfie1.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $absensiId = $checkin->json('data.id');

        // 4. Admin rejects attendance -> teknisi becomes off_duty and receives rejection notification
        Sanctum::actingAs($adminUser);
        $this->patchJson("/api/attendance/{$absensiId}/verify", [
            'status_verifikasi' => 'ditolak',
            'alasan_penolakan' => 'Foto buram, mohon foto ulang.',
        ])->assertStatus(200);

        $this->assertEquals('off_duty', $teknisiUser->teknisi->fresh()->status_duty);

        // 5. Teknisi can RE-CHECK-IN after rejection!
        Sanctum::actingAs($teknisiUser);
        $this->post('/api/attendance', [
            'latitude' => -7.3385,
            'longitude' => 112.7955,
            'is_mock_location' => 0,
            'tipe' => 'masuk',
            'foto' => UploadedFile::fake()->image('selfie2.jpg', 300, 300),
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.status_verifikasi', 'menunggu');

        // 6. Admin verifies valid -> teknisi becomes on_duty
        Sanctum::actingAs($adminUser);
        $this->patchJson("/api/attendance/{$absensiId}/verify", [
            'status_verifikasi' => 'valid',
        ])->assertStatus(200);

        $this->assertEquals('on_duty', $teknisiUser->teknisi->fresh()->status_duty);
        $this->assertTrue(
            Notifikasi::where('id_user_tujuan', $teknisiUser->id)
                ->where('tipe', 'absensi')
                ->where('judul', 'like', '%Valid%')
                ->exists()
        );
    }

    public function test_full_pelanggan_package_request_trouble_ticket_teknisi_completion_and_billing_flow(): void
    {
        Storage::fake('public');

        $pelangganUser = User::where('email', 'pelanggan1@wayconet.id')->firstOrFail();
        $adminUser = User::where('email', 'admin@wayconet.id')->firstOrFail();
        $teknisiUser = User::where('email', 'teknisi1@wayconet.id')->firstOrFail(); // on_duty today
        $bisnisPaket = PaketInternet::where('kecepatan_mbps', 100)->firstOrFail();

        // 1. Pelanggan requests upgrade package to Bisnis 100 Mbps
        Sanctum::actingAs($pelangganUser);
        $pkgReq = $this->postJson('/api/package-requests', [
            'id_paket_baru' => $bisnisPaket->id,
            'catatan' => 'Upgrade untuk kebutuhan kantor rumahan',
        ])->assertStatus(201)
            ->assertJsonPath('data.tipe', 'upgrade')
            ->assertJsonPath('data.status', 'menunggu');

        $pkgReqId = $pkgReq->json('data.id');

        // 2. Admin sees pending package count in dashboard summary & approves it
        Sanctum::actingAs($adminUser);
        $this->getJson('/api/dashboard/summary')
            ->assertStatus(200)
            ->assertJsonPath('data.perlu_tindakan.pengajuan_paket', 2); // 1 seeded + 1 new

        $approvedPkg = $this->patchJson("/api/package-requests/{$pkgReqId}", [
            'status' => 'disetujui',
            'buat_tiket' => true,
            'buat_tagihan' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui');

        $this->assertEquals($bisnisPaket->id, $pelangganUser->pelanggan->fresh()->id_paket);
        $this->assertNotNull($approvedPkg->json('data.id_tiket_instalasi'));

        // 3. Pelanggan submits a trouble ticket
        Sanctum::actingAs($pelangganUser);
        $createdTicket = $this->postJson('/api/tickets', [
            'jenis' => 'gangguan',
            'judul' => 'Modem LOS Merah Total',
            'prioritas' => 'tinggi',
            'deskripsi' => 'Koneksi mati sejak hujan deras sore ini.',
        ])->assertStatus(201);
        $ticketId = $createdTicket->json('data.id');

        // 4. Admin assigns ticket to On-Duty Teknisi 1
        Sanctum::actingAs($adminUser);
        $this->postJson("/api/tickets/{$ticketId}/assign", [
            'id_teknisi' => $teknisiUser->teknisi->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'ditugaskan');

        // 5. Teknisi starts and completes ticket with photo proof & completion notes
        Sanctum::actingAs($teknisiUser);
        $this->patchJson("/api/tickets/{$ticketId}/start")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'dikerjakan');

        $this->post("/api/tickets/{$ticketId}/complete", [
            'foto_bukti' => UploadedFile::fake()->image('bukti_selesai.jpg', 400, 400),
            'catatan_penyelesaian' => 'Sudah diganti konektor SC/APC dan redaman normal -18 dBm.',
        ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.catatan_penyelesaian', 'Sudah diganti konektor SC/APC dan redaman normal -18 dBm.');

        // 6. Pelanggan sees completed ticket with proof URL & notes
        Sanctum::actingAs($pelangganUser);
        $pelTickets = $this->getJson('/api/tickets')->assertStatus(200);
        $matched = collect($pelTickets->json('data'))->firstWhere('id', $ticketId);
        $this->assertEquals('selesai', $matched['status']);
        $this->assertNotNull($matched['foto_bukti_url']);
        $this->assertEquals('Sudah diganti konektor SC/APC dan redaman normal -18 dBm.', $matched['catatan_penyelesaian']);

        // 7. Admin issues a new bill -> Pelanggan pays -> status becomes lunas & Admin gets notified
        Sanctum::actingAs($adminUser);
        $newBill = $this->postJson('/api/bills', [
            'id_pelanggan' => $pelangganUser->pelanggan->id,
            'periode' => Carbon::now()->addMonths(2)->format('Y-m'),
            'jatuh_tempo' => Carbon::now()->addMonths(2)->day(10)->toDateString(),
        ])->assertStatus(201);
        $billId = $newBill->json('data.id');

        Sanctum::actingAs($pelangganUser);
        $this->postJson('/api/payments', [
            'id_tagihan' => $billId,
            'metode_bayar' => 'QRIS',
        ])->assertStatus(201)
            ->assertJsonPath('data.tagihan.status', 'lunas');

        $this->assertTrue(
            Notifikasi::where('id_user_tujuan', $adminUser->id)
                ->where('tipe', 'pembayaran')
                ->exists()
        );
    }
}
