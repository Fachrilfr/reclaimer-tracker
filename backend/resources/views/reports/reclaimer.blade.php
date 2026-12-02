@php
    use App\Support\Reports\ReclaimerReportExcel as Fmt;
    $kg = fn ($v) => $v === null ? '–' : number_format($v, 2, ',', '.');
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.') . '%';
    $s = $report['summary'];
    $period = Fmt::date($report['start']) . ($report['start'] === $report['end'] ? '' : ' – ' . Fmt::date($report['end']));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Reclaimer {{ $report['period_label'] }}</title>
@include('reports.partials.style')
</head>
<body>
<header>
    <img src="{{ $logo }}" alt="Indofood CBP">
    <div class="title">Material Balance &amp; B3 Tracker<br>Laporan Reclaimer {{ $report['period_label'] }} · {{ $period }}</div>
</header>
<footer>Dibuat {{ Fmt::dateTime($report['generated_at']) }} WIB oleh {{ $generatedBy }} · Angka dari proses yang sudah selesai, dihitung pada tanggal dan shift input awalnya.</footer>

<div>
<h1>Laporan Reclaimer {{ $report['period_label'] }}</h1>
<div class="meta">Periode {{ $period }}</div>

<table class="kpi kpi-5"><tr>
    <td><div class="box"><div class="label">Tinta X masuk</div><div class="value">{{ $kg($s['input']) }} kg</div></div></td>
    <td><div class="box"><div class="label">Hasil solvent</div><div class="value">{{ $kg($s['recovery']) }} kg</div></div></td>
    <td><div class="box"><div class="label">Hasil residu</div><div class="value">{{ $kg($s['residue']) }} kg</div></div></td>
    <td><div class="box"><div class="label">Persentase solvent</div><div class="value {{ $s['chain_count'] && $s['recovery_rate'] < $report['target_recovery_rate'] ? 'bad' : '' }}">{{ $s['chain_count'] ? $pct($s['recovery_rate']) : '–' }}</div></div></td>
    <td><div class="box"><div class="label">{{ $report['solvent']['closing_is_current'] ? 'Saldo solvent saat ini' : 'Saldo solvent akhir' }}</div><div class="value">{{ $kg($report['solvent']['closing']) }} kg</div></div></td>
</tr></table>
</div>

<table class="two"><tr>
<td class="col">
    <h2>Saldo solvent</h2>
    <div class="muted">Bertambah dari hasil solvent tiap input (termasuk proses yang belum selesai), berkurang saat solvent diambil.</div>
    <table>
        <tr><td>Saldo awal</td><td class="num">{{ $kg($report['solvent']['opening']) }} kg</td></tr>
        <tr><td>Hasil solvent masuk</td><td class="num">+{{ $kg($report['solvent']['recovered']) }} kg</td></tr>
        <tr><td>Solvent dipakai</td><td class="num">−{{ $kg($report['solvent']['used']) }} kg</td></tr>
        @if ($report['solvent']['adjustment'])
            <tr><td>Penyesuaian</td><td class="num">{{ $kg($report['solvent']['adjustment']) }} kg</td></tr>
        @endif
        <tr><td><strong>{{ $report['solvent']['closing_is_current'] ? 'Saldo saat ini' : 'Saldo akhir' }}</strong></td><td class="num"><strong>{{ $kg($report['solvent']['closing']) }} kg</strong></td></tr>
    </table>
</td>
<td class="col">
    <h2>Maintenance mesin</h2>
    @if ($report['maintenance']['count'])
        <table>
            <thead><tr><th>Mulai</th><th>Alasan</th><th class="num">Durasi</th></tr></thead>
            @foreach ($report['maintenance']['rows'] as $m)
                <tr><td>{{ Fmt::dateTime($m['start']) }}</td><td>{{ $m['reason'] }}</td><td class="num">{{ number_format($m['minutes_in_period'], 0, ',', '.') }} menit</td></tr>
            @endforeach
        </table>
        <div class="muted">Total downtime di periode: {{ number_format($report['maintenance']['total_minutes'], 0, ',', '.') }} menit.</div>
    @else
        <div class="empty">Tidak ada maintenance di periode ini.</div>
    @endif
</td>
</tr></table>

<div class="keep">
<h2>Perbandingan per regu</h2>
<p>Hasil residu dicatat pada regu dan tanggal penyelesaian proses.</p>
<table>
    <thead><tr><th>Regu</th><th>Hasil solvent (kg)</th><th>Hasil residu (kg)</th><th>Pemakaian solvent (kg)</th></tr></thead>
    @foreach ($report['by_regu'] as $row)
        <tr><td>{{ $row['regu'] }}</td><td>{{ $kg($row['recovery']) }}</td><td>{{ $kg($row['residue']) }}</td><td>{{ $kg($row['used']) }}</td></tr>
    @endforeach
</table>
</div>
<div class="keep">
<h2>Perbandingan per shift</h2>
<table>
    <thead><tr><th>Shift</th><th class="num">Total proses</th><th class="num">Tinta X masuk (kg)</th><th class="num">Hasil solvent (kg)</th><th class="num">Hasil residu (kg)</th><th class="num">Persentase solvent</th></tr></thead>
    @foreach ($report['by_shift'] as $row)
        <tr>
            <td>{{ $row['shift'] }}</td><td class="num">{{ $row['chain_count'] }}</td><td class="num">{{ $kg($row['input']) }}</td>
            <td class="num">{{ $kg($row['recovery']) }}</td><td class="num">{{ $kg($row['residue']) }}</td>
            <td class="num {{ $row['chain_count'] && $row['recovery_rate'] < $report['target_recovery_rate'] ? 'bad' : '' }}">{{ $row['chain_count'] ? $pct($row['recovery_rate']) : '–' }}</td>
        </tr>
    @endforeach
</table>
</div>

@if ($report['breakdown'])
    @php $unitLabel = ['day' => 'Hari', 'week' => 'Minggu', 'month' => 'Bulan'][$report['breakdown']['unit']]; @endphp
<div class="keep">
    <h2>Rincian per {{ strtolower($unitLabel) }}</h2>
    <table>
        <thead><tr><th>{{ $unitLabel }}</th><th class="num">Total proses</th><th class="num">Tinta X masuk (kg)</th><th class="num">Hasil solvent (kg)</th><th class="num">Hasil residu (kg)</th><th class="num">Persentase solvent</th></tr></thead>
        @foreach ($report['breakdown']['rows'] as $row)
            <tr>
                <td>{{ $report['breakdown']['unit'] === 'month' ? Fmt::month($row['start']) : ($row['start'] === $row['end'] ? Fmt::date($row['start']) : Fmt::date($row['start']) . ' – ' . Fmt::date($row['end'])) }}</td>
                <td class="num">{{ $row['chain_count'] }}</td><td class="num">{{ $kg($row['input']) }}</td><td class="num">{{ $kg($row['recovery']) }}</td>
                <td class="num">{{ $kg($row['residue']) }}</td>
                <td class="num {{ $row['chain_count'] && $row['recovery_rate'] < $report['target_recovery_rate'] ? 'bad' : '' }}">{{ $row['chain_count'] ? $pct($row['recovery_rate']) : '–' }}</td>
            </tr>
        @endforeach
    </table>
</div>
@endif

<div>
<h2>Proses di bawah toleransi dan tinjauan supervisor</h2>
@if (count($report['below_target']))
    <table>
        <thead><tr><th>Proses</th><th>Tanggal</th><th>Shift awal</th><th class="num">Solvent</th><th class="num">Toleransi</th><th>Tinjauan supervisor</th></tr></thead>
        @foreach ($report['below_target'] as $c)
            <tr>
                <td>{{ $c['batch_number'] }}@if ($c['batch_count'] > 1)<br><span class="muted">{{ $c['batch_count'] - 1 }} input lanjutan</span>@endif</td>
                <td>{{ Fmt::date($c['date']) }}</td><td>{{ $c['shift'] }}</td>
                <td class="num bad">{{ $pct($c['recovery_rate']) }}</td><td class="num">{{ $pct($c['target_recovery_rate']) }}</td>
                <td>{!! $c['review'] ? e($c['review']['by']) . ': ' . e($c['review']['notes']) : '<span class="muted">Belum ditinjau</span>' !!}</td>
            </tr>
        @endforeach
    </table>
@else
    <div class="empty">Tidak ada proses di bawah toleransi di periode ini.</div>
@endif
</div>

@if (count($report['temp_abnormal']))
<div>
    <h2>Input dengan suhu di luar normal</h2>
    <table>
        <thead><tr><th>No. input</th><th>Tanggal</th><th>Shift</th><th class="num">Suhu oli</th><th class="num">Suhu uap</th></tr></thead>
        @foreach ($report['temp_abnormal'] as $b)
            <tr><td>{{ $b['batch_number'] }}</td><td>{{ Fmt::date($b['date']) }}</td><td>{{ $b['shift'] }}</td><td class="num">{{ number_format($b['oil_temp'], 1, ',', '.') }} °C</td><td class="num">{{ number_format($b['vapour_temp'], 1, ',', '.') }} °C</td></tr>
        @endforeach
    </table>
</div>
@endif

@if (count($report['solvent_usages']))
<div class="keep">
    <h2>Pemakaian solvent</h2>
    <div class="muted">Solvent yang diambil dari saldo hasil solvent. Tidak masuk ke mesin dan tidak ikut dihitung sebagai bahan masuk.</div>
    <table>
        <thead><tr><th>Tanggal</th><th>Shift</th><th>Keperluan</th><th class="num">Saldo sebelum</th><th class="num">Berat diambil</th><th class="num">Saldo sesudah</th><th>Dicatat oleh</th></tr></thead>
        @foreach ($report['solvent_usages'] as $u)
            <tr><td>{{ Fmt::date($u['date']) }}</td><td>{{ $u['shift'] }}@if ($u['regu']) · Regu {{ $u['regu'] }}@endif</td><td>{{ $u['purpose'] }}@if ($u['notes'])<br><span class="muted">{{ $u['notes'] }}</span>@endif</td><td class="num">{{ $kg($u['balance_before']) }} kg</td><td class="num">{{ $kg($u['weight']) }} kg</td><td class="num">{{ $kg($u['balance_after']) }} kg</td><td>{{ $u['used_by'] }}</td></tr>
        @endforeach
    </table>
</div>
@endif

<div class="page-break">
<h2>Rincian proses</h2>
@if (count($report['chains']))
    <table>
        <thead><tr><th>Proses</th><th>Tanggal</th><th>Shift</th><th>Operator</th><th class="num">Tinta X</th><th class="num">Solvent</th><th class="num">Hasil residu</th><th class="num">Persentase solvent</th></tr></thead>
        @foreach ($report['chains'] as $c)
            @foreach ($c['inputs'] as $i)
                <tr>
                    <td>{{ $i['batch_number'] }}@if ($c['batch_count'] > 1)<br><span class="muted">{{ $i['is_continuation'] ? 'Input lanjutan' : 'Input awal' }}</span>@endif</td>
                    <td>{{ Fmt::date($i['date']) }}</td><td>{{ $i['shift'] }}</td><td>{{ $i['operator'] }}</td>
                    <td class="num">{{ $kg($i['input']) }}</td><td class="num">{{ $kg($i['recovery']) }}</td>
                    <td class="num">{{ $kg($i['residue']) }}</td>
                    <td class="num {{ $i['recovery_rate'] !== null && $c['is_below_target'] ? 'bad' : '' }}">{{ $i['recovery_rate'] !== null ? $pct($i['recovery_rate']) : ($i['is_last'] && ! $c['is_complete'] ? 'Belum selesai' : '–') }}</td>
                </tr>
            @endforeach
        @endforeach
    </table>
    <div class="muted">Berat dalam kg. Tinta X dicatat di input awal; hasil residu dan persentase solvent satu proses tampil di input terakhirnya.</div>
@else
    <div class="empty">Belum ada input di periode ini.</div>
@endif
</div>

</body>
</html>
