<?php

namespace Tests\Feature;

use App\Actions\SendStorageReminders;
use App\Models\B3Pallet;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Alur limbah B3: operator mengisi pallet sampai penuh (terkirim ke TPS), HSE
 * memantau di Limbah B3, lalu menyerahkannya ke vendor lewat surat jalan.
 */
class WasteFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-10-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(string $nik): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(User::where('nik', $nik)->first(), 'sanctum');
    }

    /** Operator menekan "mulai diisi" pada $start dan "penuh" pada $full (terkirim ke TPS). */
    private function fullPallet(string $start, ?string $full): int
    {
        $this->as('10000001');
        Carbon::setTestNow("{$start} 08:00:00");
        $id = $this->postJson('/api/pallets')->assertCreated()->json('data.id');
        if ($full) {
            Carbon::setTestNow("{$full} 15:00:00");
            $this->postJson("/api/pallets/{$id}/full")->assertOk();
        }
        Carbon::setTestNow('2026-10-20 10:00:00');

        return $id;
    }

    private function suratJalan(array $overrides = []): array
    {
        return $overrides + [
            'surat_jalan_number' => 'SJ/IDF/2026/10/001',
            'vendor_id' => Vendor::orderBy('id')->value('id'),
            'handover_date' => '2026-10-20',
            'weight_kg' => 612.5,
            'vendor_officer_name' => 'Petugas PPLI',
            'notes' => null,
            'file' => UploadedFile::fake()->create('surat-jalan.pdf', 120, 'application/pdf'),
        ];
    }

    public function test_hse_sees_operator_pallets_by_location(): void
    {
        $atTps = $this->fullPallet('2026-07-26', '2026-08-01');
        $this->fullPallet('2026-10-18', null);

        $response = $this->as('30000001')->getJson('/api/b3/pallets')->assertOk();
        $response->assertJsonPath('meta.counts.tps', 1)
            ->assertJsonPath('meta.counts.reclaimer', 1)
            ->assertJsonPath('meta.counts.diserahkan', 0)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $atTps)
            ->assertJsonPath('data.0.location', 'tps')
            ->assertJsonPath('data.0.drum_count', 3)
            ->assertJsonPath('data.0.sent_to_tps_at', '2026-08-01')
            // Masa simpan 90 hari sejak sampai di TPS 1 Agustus: 30 Okt, sisa 10 hari
            ->assertJsonPath('data.0.storage.days_remaining', 10)
            ->assertJsonPath('data.0.storage.level', 'mendesak')
            ->assertJsonPath('meta.needs_action', 1);

        // Pallet di area reclaimer belum terhitung masa simpannya
        $this->getJson('/api/b3/pallets?lokasi=reclaimer')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.location', 'reclaimer')
            ->assertJsonPath('data.0.storage.level', 'reclaimer')
            ->assertJsonPath('data.0.storage.days_remaining', null)
            ->assertJsonPath('data.0.expiry_date', null);
    }

    public function test_reminders_follow_levels_and_critical_repeats_daily(): void
    {
        $id = $this->fullPallet('2026-07-26', '2026-08-01');
        // Pallet yang masih diisi sejak lama tidak pernah dapat pengingat masa simpan
        $this->fullPallet('2026-06-01', null);
        $reminders = app(SendStorageReminders::class);

        // Sisa 10 hari: mendesak, sekali saja
        $this->assertSame(1, $reminders->handle(Carbon::parse('2026-10-20 07:00')));
        $this->assertSame(0, $reminders->handle(Carbon::parse('2026-10-20 07:00')));
        $this->assertSame(0, $reminders->handle(Carbon::parse('2026-10-21 07:00')));

        // Sisa 7 hari ke bawah: kritis, dikirim ulang tiap hari
        $this->assertSame(1, $reminders->handle(Carbon::parse('2026-10-23 07:00')));
        $this->assertSame(1, $reminders->handle(Carbon::parse('2026-10-24 07:00')));

        $hse = User::where('nik', '30000001')->first();
        $this->assertSame(3, $hse->notifications()->count());
        $this->assertSame("/limbah-b3?lokasi=semua&sorot=pallet-{$id}", $hse->notifications()->first()->data['url']);
        $this->assertSame(0, User::where('nik', '20000001')->first()->notifications()->count());

        $this->as('30000001')->getJson('/api/b3/reminders')->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.level', 'kritis')
            ->assertJsonPath('data.0.days_remaining', 6);

        B3Pallet::whereKey($id)->update(['drum_count' => 20]);
        // Setelah diserahkan lewat surat jalan, pengingat berhenti
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$id]]))->assertCreated();
        $this->assertSame(0, $reminders->handle(Carbon::parse('2026-10-25 07:00')));
    }

    public function test_surat_jalan_hands_over_tps_pallets_and_closes_them(): void
    {
        $first = $this->fullPallet('2026-08-01', '2026-08-07');
        $second = $this->fullPallet('2026-08-10', '2026-08-16');

        $this->as('30000001')->getJson('/api/surat-jalan/create')->assertOk()
            ->assertJsonCount(2, 'data.pallets')
            ->assertJsonPath('data.min_pallets', 1)
            ->assertJsonCount(2, 'data.vendors');

        B3Pallet::whereIn('id', [$first, $second])->update(['drum_count' => 10]);
        $data = $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$first, $second]]))
            ->assertCreated()
            ->assertJsonPath('data.number', 'SJ/IDF/2026/10/001')
            ->assertJsonPath('data.total_pallets', 2)
            ->assertJsonPath('data.weight_kg', 612.5)
            ->assertJsonPath('data.file_name', 'surat-jalan.pdf')
            ->json('data');

        $this->assertSame('transported', B3Pallet::find($first)->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'create', 'entity_type' => 'surat_jalan']);

        // Pallet pindah ke "diserahkan" dengan nomor surat jalannya
        $this->getJson('/api/b3/pallets?lokasi=diserahkan')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.storage.level', 'diserahkan')
            ->assertJsonPath('data.0.surat_jalan.number', 'SJ/IDF/2026/10/001');
        $this->getJson('/api/surat-jalan/create')->assertJsonCount(0, 'data.pallets');

        // Pallet yang sudah diserahkan tidak bisa diserahkan lagi
        $this->postJson('/api/surat-jalan', $this->suratJalan(['surat_jalan_number' => 'SJ-002', 'pallet_ids' => [$first]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['pallet_ids']);

        // Arsip: cari per pallet, vendor, bulan; bukti bisa diunduh
        $this->getJson('/api/surat-jalan?q='.B3Pallet::find($second)->pallet_number)->assertJsonCount(1, 'data');
        $this->getJson('/api/surat-jalan?q=Wastec')->assertJsonCount(0, 'data');
        $this->getJson('/api/surat-jalan?bulan=2026-10')->assertJsonCount(1, 'data');
        $this->getJson('/api/surat-jalan?bulan=2026-09')->assertJsonCount(0, 'data');
        $this->getJson("/api/surat-jalan/{$data['id']}/file")->assertOk()
            ->assertJsonPath('data.filename', 'surat-jalan.pdf')
            ->assertJsonPath('data.content_type', 'application/pdf');
    }

    public function test_remaining_drums_can_be_shipped_on_a_second_surat_jalan(): void
    {
        $shared = $this->fullPallet('2026-08-01', '2026-08-07');
        $other = $this->fullPallet('2026-08-10', '2026-08-16');
        B3Pallet::whereKey($shared)->update(['drum_count' => 21]);
        B3Pallet::whereKey($other)->update(['drum_count' => 19]);

        $first = $this->as('30000001')->postJson('/api/surat-jalan', $this->suratJalan([
            'pallet_ids' => [$shared],
            'quantities' => [$shared => 20],
        ]))->assertCreated()->json('data.id');

        $second = $this->suratJalan(['surat_jalan_number' => 'SJ-002', 'pallet_ids' => [$shared, $other]]);
        $this->postJson('/api/surat-jalan', $second + ['quantities' => [$shared => 2, $other => 18]])
            ->assertUnprocessable()->assertJsonValidationErrors(['pallet_ids']);
        $secondId = $this->postJson('/api/surat-jalan', $second + ['quantities' => [$shared => 1, $other => 19]])
            ->assertCreated()->assertJsonPath('data.total_drums', 20)->json('data.id');

        $this->assertDatabaseHas('surat_jalan_pallets', ['surat_jalan_id' => $first, 'pallet_id' => $shared, 'drum_count' => 20]);
        $this->assertDatabaseHas('surat_jalan_pallets', ['surat_jalan_id' => $secondId, 'pallet_id' => $shared, 'drum_count' => 1]);
        $this->getJson('/api/surat-jalan/create')->assertOk()->assertJsonCount(0, 'data.pallets');
    }

    public function test_surat_jalan_rules(): void
    {
        $atTps = $this->fullPallet('2026-08-01', '2026-08-07');
        $this->fullPallet('2026-10-18', null);
        $filling = B3Pallet::where('status', 'filling')->value('id');

        $this->as('30000001');
        // Petugas vendor, berat, dan pallet wajib; bukti opsional
        $this->postJson('/api/surat-jalan', $this->suratJalan(['file' => null, 'vendor_officer_name' => '', 'weight_kg' => null, 'pallet_ids' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors(['vendor_officer_name', 'weight_kg', 'pallet_ids'])
            ->assertJsonMissingValidationErrors(['file']);
        // Bukti harus PDF, JPG, atau PNG
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$atTps], 'file' => UploadedFile::fake()->create('bukti.docx', 10)]))
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        // Pallet yang masih diisi di reclaimer belum bisa diserahkan
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$filling]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['pallet_ids']);
        // Serah terima tidak boleh sebelum pallet sampai di TPS
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$atTps], 'handover_date' => '2026-08-06']))
            ->assertUnprocessable()->assertJsonValidationErrors(['handover_date']);

        $this->assertDatabaseCount('surat_jalan', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles('surat-jalan'));

        B3Pallet::whereKey($atTps)->update(['drum_count' => 21]);
        foreach ([19, 21] as $n) {
            $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$atTps], 'quantities' => [$atTps => $n]]))
                ->assertUnprocessable();
        }
        // Tanpa bukti tetap tersimpan; unduhan bukti menjawab 404
        $id = $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$atTps], 'quantities' => [$atTps => 20], 'file' => null]))->assertCreated()->json('data.id');
        $this->assertDatabaseHas('surat_jalan', ['id' => $id, 'file_path_surat_jalan' => null, 'vendor_officer_name' => 'Petugas PPLI']);
        $this->assertSame(1, B3Pallet::find($atTps)->remainingDrums());
        $this->getJson("/api/surat-jalan/{$id}/file")->assertNotFound();
        // Nomor surat jalan unik
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [$atTps]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['surat_jalan_number']);
    }

    public function test_access_follows_matrix(): void
    {
        $this->as('20000001')->getJson('/api/b3/pallets')->assertOk();
        $this->getJson('/api/surat-jalan')->assertOk();
        $this->postJson('/api/surat-jalan', $this->suratJalan(['pallet_ids' => [1]]))->assertForbidden();

        $this->as('40000001')->getJson('/api/surat-jalan')->assertOk();
        $this->as('10000001')->getJson('/api/b3/pallets')->assertForbidden();
        $this->getJson('/api/surat-jalan')->assertForbidden();
    }
}
