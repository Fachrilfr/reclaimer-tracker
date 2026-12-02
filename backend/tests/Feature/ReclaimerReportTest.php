<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReclaimerReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Saldo awal solvent tercatat 1 Sep, sebelum periode yang diuji
        Carbon::setTestNow('2026-09-01 08:00:00');
        $this->seed(DatabaseSeeder::class);
        $operator = User::where('nik', '10000001')->first();
        $shift = Shift::orderBy('id')->value('id');

        // Saldo awal 1000 kg. Batch di 3 Okt dan 15 Okt, masing-masing disimpan pada harinya,
        // lalu solvent diambil dari saldo di hari yang sama.
        foreach ([['2026-10-03', 500, 200, 200], ['2026-10-15', 500, 100, 100]] as [$date, $ink, $recovery, $solvent]) {
            Carbon::setTestNow("{$date} 14:00:00");
            $this->app['auth']->forgetGuards();
            $this->actingAs($operator, 'sanctum')->postJson('/api/batches', [
                'date' => $date, 'regu' => 'A', 'shift_id' => $shift, 'is_continuation' => false, 'process_status' => 'completed',
                'ink_weight' => $ink, 'recovery_weight' => $recovery,
                'oil_temp' => $date === '2026-10-15' ? 170 : 140, 'vapour_temp' => 50,
            ])->assertCreated();
            $this->postJson('/api/solvent-usages', [
                'date' => $date, 'regu' => 'A', 'shift_id' => $shift, 'weight' => $solvent, 'purpose' => 'Pencucian mesin cetak',
            ])->assertCreated();
        }
        Carbon::setTestNow('2026-10-20 10:00:00');
        $this->as('20000001');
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

    public function test_monthly_report_matches_dashboard(): void
    {
        $report = $this->getJson('/api/reports/reclaimer?period=month&date=2026-10-20')->assertOk()->json('data');
        $dashboard = $this->getJson('/api/dashboard?period=month&date=2026-10-20')->json('data');

        foreach (['input', 'recovery', 'residue', 'recovery_rate', 'chain_count'] as $key) {
            $this->assertSame($dashboard['totals'][$key], $report['summary'][$key], $key);
        }
        $this->assertSame($report['by_regu'], $dashboard['by_regu']);
        $this->assertSame(300, $report['by_regu'][0]['used']);
        // Bahan masuk = Tinta X saja: (200 + 100) / (500 + 500) = 30%
        $this->assertEquals(30, $report['summary']['recovery_rate']);
        $this->assertSame('week', $report['breakdown']['unit']);
        $this->assertCount(2, $report['chains']);
        $this->assertCount(1, $report['below_target']);      // 100/500 = 20%
        $this->assertCount(1, $report['temp_abnormal']);

        // Saldo: 1000 + 200 - 200 + 100 - 100 = 1000. Pemakaian solvent dari catatan terpisah.
        $this->assertCount(2, $report['solvent_usages']);
        $this->assertSame('Pencucian mesin cetak', $report['solvent_usages'][0]['purpose']);
        // 3 Okt: saldo 1000 + 200 hasil solvent = 1200 sebelum diambil 200
        $this->assertEquals(1200, $report['solvent_usages'][0]['balance_before']);
        $this->assertEquals(1000, $report['solvent_usages'][0]['balance_after']);
        $this->assertEquals(1000, $report['solvent']['opening']);
        $this->assertEquals(300, $report['solvent']['used']);
        $this->assertEquals(300, $report['solvent']['recovered']);
        $this->assertEquals(1000, $report['solvent']['closing']);
    }

    public function test_process_details_list_each_input_without_repeating_ink_or_residue(): void
    {
        $shift = Shift::orderBy('id')->value('id');
        $form = ['date' => '2026-10-20', 'regu' => 'B', 'shift_id' => $shift, 'oil_temp' => 140, 'vapour_temp' => 50];
        $this->as('10000001');
        $root = $this->postJson('/api/batches', $form + [
            'is_continuation' => false, 'process_status' => 'in_progress', 'ink_weight' => 500, 'recovery_weight' => 100,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/batches', $form + [
            'is_continuation' => true, 'parent_batch_id' => $root, 'process_status' => 'completed', 'ink_weight' => 0, 'recovery_weight' => 50,
        ])->assertCreated();

        $inputs = $this->as('20000001')->getJson('/api/reports/reclaimer?period=day&date=2026-10-20')->assertOk()->json('data.chains.0.inputs');

        // Input awal: Tinta X dan solvent sendiri, residu belum tampil
        $this->assertEquals([500, 100, null, null], [$inputs[0]['input'], $inputs[0]['recovery'], $inputs[0]['residue'], $inputs[0]['recovery_rate']]);
        // Input selesai: tanpa Tinta X, solvent sendiri, residu dan persentase proses: 500 - 150 = 350, 150/500 = 30%
        $this->assertEquals([null, 50, 350, 30], [$inputs[1]['input'], $inputs[1]['recovery'], $inputs[1]['residue'], $inputs[1]['recovery_rate']]);

        $rows = $this->getJson('/api/batches?from=2026-10-20&to=2026-10-20')->assertOk()->json('data');
        $this->assertSame([false, true], array_column($rows, 'is_chain_last'));
    }

    public function test_weekly_report_runs_seven_days_from_the_chosen_start(): void
    {
        $report = $this->getJson('/api/reports/reclaimer?period=week&date=2026-10-12')->assertOk()->json('data');

        $this->assertSame('2026-10-12', $report['start']);
        $this->assertSame('2026-10-18', $report['end']);
        $this->assertSame('day', $report['breakdown']['unit']);
        $this->assertCount(7, $report['breakdown']['rows']);
        $this->assertSame(1, $report['summary']['chain_count']);
        // Saldo awal minggu ini = saldo setelah batch 3 Okt
        $this->assertEquals(1000, $report['solvent']['opening']);
        $this->assertEquals(100, $report['solvent']['used']);
    }

    public function test_weekly_report_accepts_a_chosen_end_date(): void
    {
        $report = $this->getJson('/api/reports/reclaimer?period=week&date=2026-10-15&end=2026-10-17')->assertOk()->json('data');
        $this->assertSame('2026-10-15', $report['start']);
        $this->assertSame('2026-10-17', $report['end']);
        $this->assertCount(3, $report['breakdown']['rows']);

        $this->getJson('/api/reports/reclaimer?period=week&date=2026-10-15&end=2026-10-14')
            ->assertUnprocessable()->assertJsonValidationErrors(['end']);
        // Paling panjang 7 hari: 15 s/d 21 Okt boleh, 15 s/d 22 Okt (8 hari) ditolak
        $this->getJson('/api/reports/reclaimer?period=week&date=2026-10-15&end=2026-10-21')->assertOk();
        $this->getJson('/api/reports/reclaimer?period=week&date=2026-10-15&end=2026-10-22')
            ->assertUnprocessable()->assertJsonValidationErrors(['end' => 'paling panjang 7 hari']);
    }

    public function test_excel_export_contains_all_sheets_with_numbers(): void
    {
        $response = $this->get('/api/reports/reclaimer/export?format=xlsx&period=month&date=2026-10-20')->assertOk();
        $this->assertStringContainsString('Laporan-Reclaimer-Bulanan-2026-10.xlsx', $response->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'uji');
        file_put_contents($path, $response->getContent());
        $book = IOFactory::load($path);
        unlink($path);
        $this->assertSame(['Ringkasan', 'Per shift', 'Per regu', 'Per Minggu', 'Proses', 'Pemakaian solvent', 'Di bawah toleransi', 'Suhu tidak normal', 'Maintenance'], $book->getSheetNames());
        $summary = $book->getSheetByName('Ringkasan');
        $this->assertSame('Tinta X masuk (kg)', $summary->getCell('A9')->getValue());
        $this->assertEquals(1000, $summary->getCell('B9')->getValue());
        $this->assertSame('Persentase solvent', $summary->getCell('A12')->getValue());
        $this->assertEquals(30, $summary->getCell('B12')->getValue());
        $usages = $book->getSheetByName('Pemakaian solvent');
        $this->assertEquals(1200, $usages->getCell('E6')->getValue()); // saldo sebelum
        $this->assertEquals(200, $usages->getCell('F6')->getValue());
        $this->assertEquals(300, $usages->getCell('F8')->getValue()); // baris total
        $this->assertSame('BR-20261015-001', $book->getSheetByName('Di bawah toleransi')->getCell('A6')->getValue());

        $this->assertDatabaseHas('audit_logs', ['action' => 'export', 'entity_type' => 'reports']);
    }

    public function test_pdf_export_is_a_pdf(): void
    {
        $response = $this->get('/api/reports/reclaimer/export?format=pdf&period=year&date=2026-10-20')->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('Laporan-Reclaimer-Tahunan-2026.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_app_receives_file_as_json(): void
    {
        // Jalur aplikasi web: berkas dikirim dalam JSON supaya tidak dicegat pengelola unduhan
        $data = $this->getJson('/api/reports/reclaimer/export?format=pdf&period=month&date=2026-10-20')
            ->assertOk()->json('data');

        $this->assertSame('Laporan-Reclaimer-Bulanan-2026-10.pdf', $data['filename']);
        $this->assertSame('application/pdf', $data['content_type']);
        $this->assertStringStartsWith('%PDF', base64_decode($data['content']));
    }

    public function test_access_and_validation(): void
    {
        $this->as('10000001')->getJson('/api/reports/reclaimer')->assertForbidden();
        foreach (['30000001', '40000001', '50000001'] as $nik) {
            $this->as($nik)->getJson('/api/reports/reclaimer')->assertOk();
        }
        $this->getJson('/api/reports/reclaimer?period=jam')->assertUnprocessable();
        $this->get('/api/reports/reclaimer/export?format=docx', ['Accept' => 'application/json'])->assertUnprocessable();
    }
}
