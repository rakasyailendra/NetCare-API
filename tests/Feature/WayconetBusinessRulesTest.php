<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\AuditLog;
use App\Models\JadwalKerja;
use App\Models\PengajuanIzin;
use App\Models\Tagihan;
use App\Models\Teknisi;
use App\Models\Tiket;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WayconetBusinessRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_dashboard_login_rejects_teknisi_and_pelanggan(): void
    {
        $resTeknisi = $this->postJson('/api/auth/login', [
            'email' => 'teknisi1@wayconet.id',
            'password' => 'password123',
            'client_type' => 'admin_dashboard',
        ]);
        $resTeknisi->assertStatus(403);

        $resPelanggan = $this->postJson('/api/auth/login', [
            'email' => 'pelanggan1@wayconet.id',
            'password' => 'password123',
            'client_type' => 'admin_dashboard',
        ]);
        $resPelanggan->assertStatus(403);

        $resAdmin = $this->postJson('/api/auth/login', [
            'email' => 'admin@wayconet.id',
            'password' => 'password123',
            'client_type' => 'admin_dashboard',
        ]);
        $resAdmin->assertStatus(200)
            ->assertJsonPath('data.user.role', 'admin_operasional');
    }

    public function test_rbac_blocks_non_superadmin_from_finance_and_regional_reports(): void
    {
        $admin = User::where('email', 'admin@wayconet.id')->firstOrFail();
        $superadmin = User::where('email', 'superadmin@wayconet.id')->firstOrFail();
        $teknisi = User::where('email', 'teknisi1@wayconet.id')->firstOrFail();

        Sanctum::actingAs($admin);
        $this->getJson('/api/reports/finance')->assertStatus(403);
        $this->getJson('/api/reports/regional')->assertStatus(403);
        $this->getJson('/api/reports/operational')->assertStatus(200);

        Sanctum::actingAs($teknisi);
        $this->getJson('/api/reports/finance')->assertStatus(403);
        $this->getJson('/api/reports/regional')->assertStatus(403);

        Sanctum::actingAs($superadmin);
        $this->getJson('/api/reports/finance')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['ringkasan', 'bulanan', 'detail']]);

        $this->getJson('/api/reports/regional')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['periode', 'wilayah']]);
    }

    public function test_anti_fake_gps_rejects_mock_location_and_uses_server_time(): void
    {
        Storage::fake('public');

        $teknisiUser = User::where('email', 'teknisi3@wayconet.id')->firstOrFail();
        // Clear today's seeded alpha record for teknisi3 so check-in can be tested cleanly
        Absensi::where('id_teknisi', $teknisiUser->teknisi->id)
            ->whereDate('tanggal', Carbon::today())
            ->delete();

        Sanctum::actingAs($teknisiUser);

        // Mock location must be rejected with 422
        $mockResp = $this->postJson('/api/attendance', [
            'latitude' => -7.2819,
            'longitude' => 112.7953,
            'is_mock_location' => true,
            'tipe' => 'masuk',
        ]);
        $mockResp->assertStatus(422)
            ->assertJsonValidationErrors(['is_mock_location']);

        // Invalid coordinates (0, 0) must be rejected with 422
        $invalidResp = $this->postJson('/api/attendance', [
            'latitude' => 0,
            'longitude' => 0,
            'is_mock_location' => false,
            'tipe' => 'masuk',
        ]);
        $invalidResp->assertStatus(422);

        // Valid attendance check-in with selfie & GPS accuracy succeeds and uses server timestamp
        $foto = UploadedFile::fake()->image('selfie.jpg', 300, 300);
        $validResp = $this->post('/api/attendance', [
            'latitude' => -7.3384,
            'longitude' => 112.7956,
            'akurasi_gps' => 9.5,
            'info_perangkat' => 'Android 14 · v2.3.0',
            'is_mock_location' => false,
            'tipe' => 'masuk',
            'foto' => $foto,
        ], ['Accept' => 'application/json']);

        $validResp->assertStatus(201)
            ->assertJsonPath('data.status_kehadiran', 'hadir')
            ->assertJsonPath('data.status_verifikasi', 'menunggu')
            ->assertJsonPath('data.akurasi_gps_masuk', 9.5);

        $this->assertEquals('on_duty', $teknisiUser->teknisi->fresh()->status_duty);

        // Valid attendance check-out with selfie foto_keluar & GPS accuracy
        $fotoKeluar = UploadedFile::fake()->image('selfie_keluar.jpg', 300, 300);
        $checkoutResp = $this->post('/api/attendance', [
            'latitude' => -7.3386,
            'longitude' => 112.7959,
            'akurasi_gps' => 11.0,
            'is_mock_location' => false,
            'tipe' => 'keluar',
            'foto' => $fotoKeluar,
        ], ['Accept' => 'application/json']);

        $checkoutResp->assertStatus(201)
            ->assertJsonPath('data.akurasi_gps_keluar', 11);
        $this->assertNotNull($checkoutResp->json('data.foto_keluar_url'));
        $this->assertEquals('off_duty', $teknisiUser->teknisi->fresh()->status_duty);
    }

    public function test_ticket_assignment_rejects_non_on_duty_technician_with_422(): void
    {
        $admin = User::where('email', 'admin@wayconet.id')->firstOrFail();
        $tiketBaru = Tiket::where('status', 'baru')->firstOrFail();
        $teknisiOffDuty = Teknisi::where('status_duty', 'off_duty')->firstOrFail();
        $teknisiOnDuty = Teknisi::where('status_duty', 'on_duty')->firstOrFail();

        Sanctum::actingAs($admin);

        // Off-duty technician must be rejected with 422
        $this->postJson("/api/tickets/{$tiketBaru->id}/assign", [
            'id_teknisi' => $teknisiOffDuty->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['id_teknisi']);

        // On-duty technician succeeds
        $this->postJson("/api/tickets/{$tiketBaru->id}/assign", [
            'id_teknisi' => $teknisiOnDuty->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'ditugaskan')
            ->assertJsonPath('data.id_teknisi', $teknisiOnDuty->id);
    }

    public function test_payment_atomically_marks_bill_lunas_and_creates_transaction(): void
    {
        $pelangganUser = User::where('email', 'pelanggan1@wayconet.id')->firstOrFail();
        $unpaidBill = Tagihan::where('id_pelanggan', $pelangganUser->pelanggan->id)
            ->where('status', 'belum_bayar')
            ->firstOrFail();

        Sanctum::actingAs($pelangganUser);

        $response = $this->postJson('/api/payments', [
            'id_tagihan' => $unpaidBill->id,
            'metode_bayar' => 'QRIS',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.tagihan.status', 'lunas')
            ->assertJsonPath('data.transaksi.status', 'sukses');

        $this->assertDatabaseHas('tagihan', [
            'id' => $unpaidBill->id,
            'status' => 'lunas',
        ]);
        $this->assertDatabaseHas('transaksi', [
            'id_tagihan' => $unpaidBill->id,
            'metode_bayar' => 'QRIS',
            'status' => 'sukses',
        ]);
    }

    public function test_attendance_export_returns_404_when_empty_and_200_for_pdf_and_excel(): void
    {
        $admin = User::where('email', 'admin@wayconet.id')->firstOrFail();
        Sanctum::actingAs($admin);

        // Empty period returns 404
        $this->get('/api/attendance/export?bulan=2020-01&format=pdf', ['Accept' => 'application/json'])
            ->assertStatus(404);

        $currentMonth = Carbon::today()->format('Y-m');

        // CSV/Excel export
        $csvRes = $this->get("/api/attendance/export?bulan={$currentMonth}&format=excel");
        $csvRes->assertStatus(200);
        $this->assertStringContainsString('text/csv', $csvRes->headers->get('Content-Type'));

        // PDF export
        $pdfRes = $this->get("/api/attendance/export?bulan={$currentMonth}&format=pdf");
        $pdfRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pdfRes->headers->get('Content-Type'));
    }

    public function test_leave_approval_updates_attendance_and_recap_edit_writes_audit_log(): void
    {
        $admin = User::where('email', 'admin@wayconet.id')->firstOrFail();
        $leave = PengajuanIzin::where('status', 'menunggu')->firstOrFail();

        Sanctum::actingAs($admin);

        $this->patchJson("/api/leave-requests/{$leave->id}", [
            'status' => 'disetujui',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui');

        $this->assertDatabaseHas('absensi', [
            'id_teknisi' => $leave->id_teknisi,
            'tanggal' => $leave->tgl_mulai->toDateString(),
            'status_kehadiran' => $leave->jenis,
            'status_verifikasi' => 'valid',
        ]);

        // Edit recap with mandatory correction reason
        $absensi = Absensi::firstOrFail();
        $this->patchJson("/api/attendance/{$absensi->id}", [
            'status_kehadiran' => 'hadir',
            'alasan_koreksi' => 'Koreksi hasil verifikasi manual lapangan',
        ])->assertStatus(200)
            ->assertJsonPath('data.alasan_koreksi', 'Koreksi hasil verifikasi manual lapangan')
            ->assertJsonPath('data.diubah_oleh', $admin->id);

        $this->assertTrue(
            AuditLog::where('action', 'edit_attendance_recap')
                ->where('auditable_id', $absensi->id)
                ->exists()
        );

        // Schedule conflict validation returns 422
        $existingJadwal = JadwalKerja::firstOrFail();
        $this->postJson('/api/schedules', [
            'id_teknisi' => $existingJadwal->id_teknisi,
            'id_shift' => $existingJadwal->id_shift,
            'id_wilayah' => $existingJadwal->id_wilayah,
            'tanggal' => $existingJadwal->tanggal->toDateString(),
        ])->assertStatus(422);
    }

    public function test_dashboard_summary_and_403_security_audit_log_and_manual_ticket(): void
    {
        $admin = User::where('email', 'admin@wayconet.id')->firstOrFail();
        $superadmin = User::where('email', 'superadmin@wayconet.id')->firstOrFail();

        // Admin accessing finance gets 403 and logs security audit event
        Sanctum::actingAs($admin);
        $this->getJson('/api/reports/finance')->assertStatus(403);
        $this->assertTrue(
            AuditLog::where('user_id', $admin->id)
                ->where('action', 'unauthorized_access_attempt')
                ->exists()
        );

        // Dashboard summary for Admin hides finance block (KNF-04)
        $adminDash = $this->getJson('/api/dashboard/summary')->assertStatus(200);
        $this->assertNull($adminDash->json('data.pembayaran_bulan_ini'));

        // Dashboard summary for Superadmin includes finance block
        Sanctum::actingAs($superadmin);
        $superDash = $this->getJson('/api/dashboard/summary')->assertStatus(200);
        $this->assertNotNull($superDash->json('data.pembayaran_bulan_ini'));

        // Manual ticket creation
        $pelangganId = \App\Models\Pelanggan::firstOrFail()->id;
        $this->postJson('/api/tickets/manual', [
            'id_pelanggan' => $pelangganId,
            'jenis' => 'gangguan',
            'judul' => 'Modem LOS Merah',
            'prioritas' => 'tinggi',
            'deskripsi' => 'Pelanggan menelepon call center karena koneksi mati total.',
        ])->assertStatus(201)
            ->assertJsonPath('data.prioritas', 'tinggi')
            ->assertJsonPath('data.status', 'baru');
    }
}
