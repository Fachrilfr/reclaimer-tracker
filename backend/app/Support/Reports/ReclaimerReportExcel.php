<?php

namespace App\Support\Reports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Ekspor Excel Laporan Reclaimer (FR-56). Gaya tampilan di ReportWorkbook. */
final class ReclaimerReportExcel extends ReportWorkbook
{
    protected function title(): string
    {
        return 'Laporan Reclaimer';
    }

    protected function build(Spreadsheet $book): void
    {
        $r = $this->report;
        $s = $r['summary'];
        $target = (float) $r['target_recovery_rate'];
        $belowTarget = fn (?float $rate) => $rate !== null && $rate < $target ? 'danger' : null;

        $this->summarySheet($book->getActiveSheet());

        $this->table($book->createSheet(), 'Per shift', 'Material balance per shift awal proses',
            ['Shift', 'Total proses', 'Input', 'Tinta X masuk (kg)', 'Hasil solvent (kg)', 'Hasil residu (kg)', 'Persentase solvent'],
            array_map(fn ($x) => [$x['shift'], $x['chain_count'], $x['batch_count'], $x['input'], $x['recovery'], $x['residue'], $x['chain_count'] ? $x['recovery_rate'] : null], $r['by_shift']),
            formats: [4 => self::KG, 5 => self::KG, 6 => self::KG, 7 => self::PERCENT],
            tones: [7 => fn ($row) => $belowTarget($row[6])],
            total: ['Total', $s['chain_count'], $s['batch_count'], $s['input'], $s['recovery'], $s['residue'], $s['chain_count'] ? $s['recovery_rate'] : null],
            empty: 'Belum ada proses selesai di periode ini.');

        $this->table($book->createSheet(), 'Per regu', 'Per regu (hasil residu pada regu penyelesai proses)',
            ['Regu', 'Hasil solvent (kg)', 'Hasil residu (kg)', 'Pemakaian solvent (kg)'],
            array_map(fn ($x) => [$x['regu'], $x['recovery'], $x['residue'], $x['used']], $r['by_regu']),
            formats: [2 => self::KG, 3 => self::KG, 4 => self::KG]);

        if ($breakdown = $r['breakdown']) {
            $label = ['day' => 'Hari', 'week' => 'Minggu', 'month' => 'Bulan'][$breakdown['unit']];
            $this->table($book->createSheet(), "Per {$label}", 'Material balance per '.strtolower($label),
                [$label, 'Total proses', 'Tinta X masuk (kg)', 'Hasil solvent (kg)', 'Hasil residu (kg)', 'Persentase solvent'],
                array_map(fn ($x) => [
                    self::bucketLabel($x, $breakdown['unit']),
                    $x['chain_count'], $x['input'], $x['recovery'], $x['residue'], $x['chain_count'] ? $x['recovery_rate'] : null,
                ], $breakdown['rows']),
                formats: [3 => self::KG, 4 => self::KG, 5 => self::KG, 6 => self::PERCENT],
                tones: [6 => fn ($row) => $belowTarget($row[5])],
                total: ['Total', $s['chain_count'], $s['input'], $s['recovery'], $s['residue'], $s['chain_count'] ? $s['recovery_rate'] : null],
                empty: 'Belum ada proses selesai di periode ini.');
        }

        $status = fn ($c) => ! $c['is_complete'] ? 'Belum selesai' : ($c['is_below_target'] ? 'Di bawah toleransi' : 'Memenuhi toleransi');
        $statusTone = ['Belum selesai' => 'warning', 'Di bawah toleransi' => 'danger', 'Memenuhi toleransi' => null];
        // Satu baris per input. Tinta X hanya di input awal; hasil residu, persentase,
        // toleransi, dan tinjauan proses hanya di input terakhir (kosong di baris lain)
        $inputRows = [];
        foreach ($r['chains'] as $c) {
            foreach ($c['inputs'] as $i) {
                $inputRows[] = [
                    $i['batch_number'], $i['is_continuation'] ? 'Lanjutan' : 'Awal', self::date($i['date']), $i['shift'], $i['regu'], $i['operator'],
                    $status($c), $i['input'], $i['recovery'], $i['residue'], $i['recovery_rate'],
                    $i['is_last'] ? $c['target_recovery_rate'] : null,
                    $i['is_last'] && $c['review'] ? "{$c['review']['by']}: {$c['review']['notes']}" : null,
                ];
            }
        }
        $this->table($book->createSheet(), 'Proses', 'Semua input dari proses yang dimulai di periode ini',
            ['No. proses', 'Input', 'Tanggal', 'Shift', 'Regu', 'Operator', 'Status', 'Tinta X masuk (kg)', 'Hasil solvent (kg)', 'Hasil residu (kg)', 'Persentase solvent', 'Toleransi saat selesai', 'Catatan tinjauan'],
            $inputRows,
            formats: [8 => self::KG, 9 => self::KG, 10 => self::KG, 11 => self::PERCENT, 12 => self::PERCENT],
            tones: [7 => fn ($row) => $statusTone[$row[6]], 11 => fn ($row) => $row[6] === 'Di bawah toleransi' && $row[10] !== null ? 'danger' : null],
            wrap: [2 => 24, 13 => 40],
            empty: 'Belum ada proses di periode ini.');

        $usages = $r['solvent_usages'];
        $this->table($book->createSheet(), 'Pemakaian solvent', 'Solvent yang diambil dari saldo hasil solvent',
            ['Tanggal', 'Shift', 'Keperluan', 'Catatan', 'Saldo sebelum (kg)', 'Berat diambil (kg)', 'Saldo sesudah (kg)', 'Dicatat oleh'],
            array_map(fn ($u) => [self::date($u['date']), $u['shift'].($u['regu'] ? ' · Regu '.$u['regu'] : ''), $u['purpose'], $u['notes'], $u['balance_before'], $u['weight'], $u['balance_after'], $u['used_by']], $usages),
            formats: [5 => self::KG, 6 => self::KG, 7 => self::KG],
            wrap: [3 => 36, 4 => 36],
            total: $usages ? ['Total', null, null, null, null, round(array_sum(array_column($usages, 'weight')), 2), null, null] : null,
            empty: 'Tidak ada solvent yang diambil dari saldo di periode ini.');

        $this->table($book->createSheet(), 'Di bawah toleransi', 'Proses selesai dengan persentase solvent di bawah toleransi',
            ['No. input awal', 'Tanggal', 'Shift awal', 'Persentase solvent', 'Toleransi saat selesai', 'Ditinjau oleh', 'Catatan tinjauan'],
            array_map(fn ($c) => [$c['batch_number'], self::date($c['date']), $c['shift'], $c['recovery_rate'], $c['target_recovery_rate'], $c['review']['by'] ?? 'Belum ditinjau', $c['review']['notes'] ?? null], $r['below_target']),
            formats: [4 => self::PERCENT, 5 => self::PERCENT],
            tones: [4 => fn () => 'danger', 6 => fn ($row) => $row[5] === 'Belum ditinjau' ? 'warning' : null],
            wrap: [7 => 48],
            empty: 'Semua proses di periode ini memenuhi toleransi solvent.',
            tab: $r['below_target'] ? self::TONES['danger'][0] : null);

        $this->table($book->createSheet(), 'Suhu tidak normal', 'Input dengan suhu di luar batas normal',
            ['No. batch', 'Tanggal', 'Shift', 'Suhu oli (°C)', 'Suhu uap (°C)'],
            array_map(fn ($b) => [$b['batch_number'], self::date($b['date']), $b['shift'], $b['oil_temp'], $b['vapour_temp']], $r['temp_abnormal']),
            formats: [4 => '0.0', 5 => '0.0'],
            empty: 'Tidak ada input dengan suhu tidak normal di periode ini.',
            tab: $r['temp_abnormal'] ? self::TONES['urgent'][0] : null);

        $this->table($book->createSheet(), 'Maintenance', 'Riwayat maintenance mesin di periode ini',
            ['Mulai', 'Selesai', 'Durasi di periode (menit)', 'Alasan', 'Catatan perbaikan', 'Dilaporkan oleh'],
            array_map(fn ($m) => [self::dateTime($m['start']), $m['end'] ? self::dateTime($m['end']) : 'Masih berlangsung', $m['minutes_in_period'], $m['reason'], $m['end_note'], $m['started_by']], $r['maintenance']['rows']),
            formats: [3 => self::MINUTES],
            tones: [2 => fn ($row) => $row[1] === 'Masih berlangsung' ? 'urgent' : null],
            wrap: [4 => 36, 5 => 36],
            total: ['Total', null, $r['maintenance']['total_minutes'], null, null, null],
            empty: 'Mesin tidak menjalani maintenance di periode ini.');
    }

    private function summarySheet(Worksheet $sheet): void
    {
        $r = $this->report;
        $s = $r['summary'];
        $rate = $s['chain_count'] ? $s['recovery_rate'] : null;
        $isBelow = $rate !== null && $rate < $r['target_recovery_rate'];
        $closing = $r['solvent']['closing_is_current'] ? 'Saldo saat ini (kg)' : 'Saldo akhir (kg)';
        $usageCount = count($r['solvent_usages']);

        $at = $this->sectionsSheet($sheet, 'Ringkasan', 'Ringkasan material balance, saldo solvent, dan maintenance', [
            ['Material balance (proses selesai)', [
                ['chains', 'Proses selesai', $s['chain_count'], null, null],
                ['batches', 'Jumlah input', $s['batch_count'], null, null],
                ['open', 'Proses belum selesai', $s['open_chain_count'], 'Tidak dihitung sampai input terakhirnya disimpan selesai', null],
                ['input', 'Tinta X masuk (kg)', $s['input'], 'Bahan masuk ke mesin reclaimer', self::KG],
                ['recovery', 'Hasil solvent (kg)', $s['recovery'], 'Solvent yang dihasilkan dari Tinta X', self::KG],
                ['residue', 'Hasil residu (kg)', $s['residue'], 'Tinta X − hasil solvent', self::KG],
                ['rate', 'Persentase solvent', $rate, $rate === null ? 'Belum ada proses selesai' : ($isBelow ? 'Di bawah toleransi' : 'Memenuhi toleransi').' · hasil solvent ÷ Tinta X', self::PERCENT],
                ['target', 'Toleransi solvent', $r['target_recovery_rate'], null, self::PERCENT],
                ['below', 'Proses di bawah toleransi', $s['below_target_count'], $s['below_target_count'] ? 'Rincian di sheet "Di bawah toleransi"' : null, null],
            ]],
            ['Saldo solvent', [
                ['opening', 'Saldo awal (kg)', $r['solvent']['opening'], null, self::KG],
                ['recovered', 'Hasil solvent masuk (kg)', $r['solvent']['recovered'], null, self::KG],
                ['used', 'Solvent dipakai (kg)', -$r['solvent']['used'], $usageCount ? "{$usageCount} kali diambil, rincian di sheet \"Pemakaian solvent\"" : 'Tidak ada pengambilan di periode ini', self::KG],
                ['adjustment', 'Penyesuaian (kg)', $r['solvent']['adjustment'], null, self::KG],
                ['closing', $closing, $r['solvent']['closing'], null, self::KG],
            ]],
            ['Maintenance mesin', [
                ['maintenance', 'Jumlah maintenance', $r['maintenance']['count'], null, null],
                ['downtime', 'Total downtime di periode (menit)', $r['maintenance']['total_minutes'], null, self::MINUTES],
            ]],
        ]);

        // Angka kunci laporan: recovery rate dan saldo akhir dicetak tebal
        $sheet->getStyle("A{$at['rate']}:B{$at['rate']}")->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle("A{$at['closing']}:B{$at['closing']}")->getFont()->setBold(true);
        $sheet->getStyle("A{$at['closing']}:C{$at['closing']}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::GRAY_600);
        if ($rate !== null) {
            $this->tone($sheet, "C{$at['rate']}", $isBelow ? 'danger' : 'success');
            if ($isBelow) {
                $sheet->getStyle("B{$at['rate']}")->getFont()->getColor()->setRGB(self::TONES['danger'][0]);
            }
        }
        if ($s['below_target_count']) {
            $this->tone($sheet, "B{$at['below']}", 'danger');
        }
        if ($s['open_chain_count']) {
            $this->tone($sheet, "B{$at['open']}", 'warning');
        }
    }
}
