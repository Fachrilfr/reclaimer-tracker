import ReguComparison from '../components/ReguComparison.jsx';
import { Recycle } from 'lucide-react';
import { useResource } from '../lib/useResource.js';
import { formatDate, formatDateTime, formatDuration, formatNumber, formatPercent } from '../lib/format.js';
import PageHeader from '../components/PageHeader.jsx';
import PeriodPicker, { usePeriodParams } from '../components/PeriodPicker.jsx';
import StatCard from '../components/StatCard.jsx';
import { BREAKDOWN_LABEL, Kg, REPORT_PERIODS, Section, bucketLabel } from '../components/ReportParts.jsx';
import DocumentPreview from '../components/DocumentPreview.jsx';
import EmptyState from '../components/EmptyState.jsx';
import { ErrorCard, LoadingCard } from '../components/LoadState.jsx';
import { Table, Td, Th } from '../components/Table.jsx';

const PERIODS = REPORT_PERIODS;

// Pengambilan solvent dari saldo di periode ini, terpisah dari batch
function SolventUsages({ usages }) {
  if (!usages.length) {
    return <p className="mt-3 text-caption text-gray-600">Tidak ada solvent yang diambil dari saldo di periode ini.</p>;
  }

  return (
    <div className="-mx-4 mt-4 sm:-mx-5">
      <Table caption="Pemakaian solvent di periode">
        <thead>
          <tr>
            <Th>Tanggal</Th>
            <Th>Keperluan</Th>
            <Th numeric>Saldo sebelum</Th>
            <Th numeric>Diambil</Th>
            <Th numeric>Saldo sesudah</Th>
          </tr>
        </thead>
        <tbody>
          {usages.map((u) => (
            <tr key={u.id}>
              <Td className="whitespace-nowrap">
                {formatDate(u.date)}
                <span className="block text-caption text-gray-600">{u.shift}{u.regu && ' · Regu ' + u.regu}</span>
              </Td>
              <Td>
                {u.purpose}
                {u.notes && <span className="block text-caption text-gray-600">{u.notes}</span>}
              </Td>
              <Td numeric className="whitespace-nowrap">
                <Kg value={u.balance_before} />
              </Td>
              <Td numeric className="whitespace-nowrap">
                <Kg value={u.weight} />
              </Td>
              <Td numeric className="whitespace-nowrap">
                <Kg value={u.balance_after} />
              </Td>
            </tr>
          ))}
        </tbody>
      </Table>
    </div>
  );
}

function ReportBody({ report }) {
  const s = report.summary;
  const target = report.target_recovery_rate;
  const below = (rate, count) => count && rate < target;

  return (
    <div className="mt-6 space-y-6">

      {/* Lima kartu sama ukuran, tanpa deskripsi: label pendek dan satu angka */}
      <div className="grid grid-cols-2 gap-4 xl:grid-cols-5">
        <StatCard label="Tinta X masuk" value={formatNumber(s.input)} unit="kg" />
        <StatCard label="Hasil solvent" value={formatNumber(s.recovery)} unit="kg" />
        <StatCard label="Hasil residu" value={formatNumber(s.residue)} unit="kg" />
        <StatCard label="Persentase solvent" value={s.chain_count ? formatPercent(s.recovery_rate) : '–'} />
        <div className="col-span-2 xl:col-span-1">
          <StatCard
            label={report.solvent.closing_is_current ? 'Saldo solvent saat ini' : 'Saldo solvent akhir'}
            value={formatNumber(report.solvent.closing)}
            unit="kg"
          />
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Section
          id="lap-solvent"
          title="Saldo solvent"
          padded
        >
          <dl className="divide-y divide-gray-100 text-body tabular-nums">
            {[
              ['Saldo awal', report.solvent.opening],
              ['Hasil solvent masuk', report.solvent.recovered],
              ['Solvent dipakai', -report.solvent.used],
              ...(report.solvent.adjustment ? [['Penyesuaian', report.solvent.adjustment]] : []),
            ].map(([label, value]) => (
              <div key={label} className="flex justify-between gap-4 py-2">
                <dt className="text-gray-600">{label}</dt>
                <dd className="text-gray-900">
                  {value > 0 && label !== 'Saldo awal' ? '+' : ''}
                  <Kg value={value} />
                </dd>
              </div>
            ))}
            <div className="flex justify-between gap-4 py-2 font-semibold">
              <dt>{report.solvent.closing_is_current ? 'Saldo saat ini' : 'Saldo akhir'}</dt>
              <dd>
                <Kg value={report.solvent.closing} />
              </dd>
            </div>
          </dl>
          <SolventUsages usages={report.solvent_usages} />
        </Section>

        <Section
          id="lap-maintenance"
          title="Maintenance mesin"
          padded={!report.maintenance.count}
        >
          {report.maintenance.count ? (
            <Table caption="Maintenance di periode">
              <thead>
                <tr>
                  <Th>Mulai</Th>
                  <Th>Alasan</Th>
                  <Th numeric>Durasi</Th>
                </tr>
              </thead>
              <tbody>
                {report.maintenance.rows.map((m) => (
                  <tr key={m.start}>
                    <Td className="whitespace-nowrap">{formatDateTime(m.start)}</Td>
                    <Td>{m.reason}</Td>
                    <Td numeric className="whitespace-nowrap">
                      {formatDuration(m.minutes_in_period)}
                    </Td>
                  </tr>
                ))}
              </tbody>
            </Table>
          ) : (
            <p className="text-body text-gray-600">Tidak ada maintenance di periode ini.</p>
          )}
        </Section>
      </div>

      <ReguComparison rows={report.by_regu} />
          <Section id="lap-shift" title="Perbandingan per shift">
        <Table caption="Perbandingan per shift">
          <thead>
            <tr>
              <Th>Shift</Th>
              <Th numeric>Total proses</Th>
              <Th numeric>Tinta X masuk</Th>
              <Th numeric>Hasil solvent</Th>
              <Th numeric>Hasil residu</Th>
              <Th numeric>Persentase solvent</Th>
            </tr>
          </thead>
          <tbody>
            {report.by_shift.map((r) => (
              <tr key={r.shift}>
                <Td className="whitespace-nowrap font-medium text-gray-900">{r.shift}</Td>
                <Td numeric>{r.chain_count}</Td>
                <Td numeric><Kg value={r.input} /></Td>
                <Td numeric><Kg value={r.recovery} /></Td>
                <Td numeric><Kg value={r.residue} /></Td>
                <Td numeric className={below(r.recovery_rate, r.chain_count) ? 'font-semibold text-danger-fg' : ''}>
                  {r.chain_count ? formatPercent(r.recovery_rate) : '–'}
                </Td>
              </tr>
            ))}
          </tbody>
        </Table>
      </Section>

      {report.breakdown && (
        <Section id="lap-rincian" title={`Rincian per ${BREAKDOWN_LABEL[report.breakdown.unit].toLowerCase()}`}>
          <Table caption={`Rincian per ${BREAKDOWN_LABEL[report.breakdown.unit].toLowerCase()}`}>
            <thead>
              <tr>
                <Th>{BREAKDOWN_LABEL[report.breakdown.unit]}</Th>
                <Th numeric>Total proses</Th>
                <Th numeric>Tinta X masuk</Th>
                <Th numeric>Hasil solvent</Th>
                <Th numeric>Hasil residu</Th>
                <Th numeric>Persentase solvent</Th>
              </tr>
            </thead>
            <tbody>
              {report.breakdown.rows.map((r) => (
                <tr key={r.start}>
                  <Td className="whitespace-nowrap">{bucketLabel(r, report.breakdown.unit)}</Td>
                  <Td numeric>{r.chain_count}</Td>
                  <Td numeric><Kg value={r.input} /></Td>
                  <Td numeric><Kg value={r.recovery} /></Td>
                  <Td numeric><Kg value={r.residue} /></Td>
                  <Td numeric className={below(r.recovery_rate, r.chain_count) ? 'font-semibold text-danger-fg' : ''}>
                    {r.chain_count ? formatPercent(r.recovery_rate) : '–'}
                  </Td>
                </tr>
              ))}
            </tbody>
          </Table>
        </Section>
      )}

      <Section
        id="lap-bawah-target"
        title="Proses di bawah toleransi"
        padded={!report.below_target.length}
      >
        {report.below_target.length ? (
          <Table caption="Proses di bawah toleransi">
            <thead>
              <tr>
                <Th>Proses</Th>
                <Th>Tanggal dan shift</Th>
                <Th numeric>Hasil solvent</Th>
                <Th numeric>Toleransi</Th>
                <Th>Tinjauan supervisor</Th>
              </tr>
            </thead>
            <tbody>
              {report.below_target.map((c) => (
                <tr key={c.root_id}>
                  <Td>
                    <span className="whitespace-nowrap font-mono text-gray-900">{c.batch_number}</span>
                    {c.batch_count > 1 && <span className="block text-caption text-gray-600">+ {c.batch_count - 1} lanjutan</span>}
                  </Td>
                  <Td className="whitespace-nowrap">
                    {formatDate(c.date)}
                    <span className="block text-caption text-gray-600">{c.shift}</span>
                  </Td>
                  <Td numeric className="font-semibold text-danger-fg">{formatPercent(c.recovery_rate)}</Td>
                  <Td numeric>{formatPercent(c.target_recovery_rate)}</Td>
                  <Td className="min-w-[14rem]">
                    {c.review ? (
                      `${c.review.by}: ${c.review.notes}`
                    ) : (
                      <span className="text-gray-600">Belum ditinjau</span>
                    )}
                  </Td>
                </tr>
              ))}
            </tbody>
          </Table>
        ) : (
          <p className="text-body text-gray-600">Tidak ada proses di bawah toleransi di periode ini.</p>
        )}
      </Section>

      {report.temp_abnormal.length > 0 && (
        <Section id="lap-suhu" title="Input dengan suhu di luar normal">
          <Table caption="Input dengan suhu di luar normal">
            <thead>
              <tr>
                <Th>No. input</Th>
                <Th>Tanggal dan shift</Th>
                <Th numeric>Suhu oli</Th>
                <Th numeric>Suhu uap</Th>
              </tr>
            </thead>
            <tbody>
              {report.temp_abnormal.map((b) => (
                <tr key={b.id}>
                  <Td className="whitespace-nowrap font-mono text-gray-900">{b.batch_number}</Td>
                  <Td className="whitespace-nowrap">
                    {formatDate(b.date)}
                    <span className="block text-caption text-gray-600">{b.shift}</span>
                  </Td>
                  <Td numeric className="whitespace-nowrap">{formatNumber(b.oil_temp, 1)} °C</Td>
                  <Td numeric className="whitespace-nowrap">{formatNumber(b.vapour_temp, 1)} °C</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        </Section>
      )}

      <Section id="lap-rangkaian" title={`Rincian proses (${report.chains.length})`} padded={!report.chains.length}>
        {report.chains.length ? (
          <details open={report.period === 'day' || report.period === 'week'}>
            <summary className="focus-ring mx-4 mb-3 inline-flex min-h-11 cursor-pointer items-center rounded text-body font-medium text-brand-blue-700 sm:mx-5">
              Tampilkan atau sembunyikan rincian
            </summary>
            <Table caption="Rincian proses">
              <thead>
                <tr>
                  <Th>Proses</Th>
                  <Th>Tanggal dan shift</Th>
                  <Th>Operator</Th>
                  <Th numeric>Tinta X</Th>
                  <Th numeric>Hasil solvent</Th>
                  <Th numeric>Hasil residu</Th>
                  <Th numeric>Persentase solvent</Th>
                </tr>
              </thead>
              <tbody>
                {/* Satu baris per input: Tinta X di input awal, residu dan persentase proses di input terakhir */}
                {report.chains.flatMap((c) =>
                  c.inputs.map((i) => (
                    <tr key={i.id}>
                      <Td>
                        <span className="whitespace-nowrap font-mono text-gray-900">{i.batch_number}</span>
                        {c.batch_count > 1 && (
                          <span className="block text-caption text-gray-600">{i.is_continuation ? 'Input lanjutan' : 'Input awal'}</span>
                        )}
                      </Td>
                      <Td className="whitespace-nowrap">
                        {formatDate(i.date)}
                        <span className="block text-caption text-gray-600">{i.shift}</span>
                      </Td>
                      <Td className="whitespace-nowrap">{i.operator}</Td>
                      <Td numeric>{i.input === null ? <span className="text-gray-600">–</span> : <Kg value={i.input} />}</Td>
                      <Td numeric><Kg value={i.recovery} /></Td>
                      <Td numeric>{i.residue === null ? <span className="text-gray-600">–</span> : <Kg value={i.residue} />}</Td>
                      <Td numeric className={i.recovery_rate !== null && c.is_below_target ? 'font-semibold text-danger-fg' : ''}>
                        {i.recovery_rate !== null ? (
                          formatPercent(i.recovery_rate)
                        ) : i.is_last && !c.is_complete ? (
                          <span className="text-caption text-gray-600">belum selesai</span>
                        ) : (
                          <span className="text-gray-600">–</span>
                        )}
                      </Td>
                    </tr>
                  )),
                )}
              </tbody>
            </Table>
          </details>
        ) : (
          <EmptyState icon={Recycle} title="Belum ada input di periode ini.">
            Pilih periode lain, atau tunggu operator mencatat input.
          </EmptyState>
        )}
      </Section>
    </div>
  );
}

export default function ReportPage() {
  const { period, anchor, end, today, isCurrent, label, query, change } = usePeriodParams(PERIODS, 'month');
  const { data, error, loading, reload } = useResource(`/reports/reclaimer?${query}`);

  return (
    <>
      <PageHeader
        title="Laporan Reclaimer"
        actions={<DocumentPreview basePath="/reports/reclaimer" title={`Laporan Reclaimer, ${label}`} query={query} />}
      />

      <div className="mt-6">
        <PeriodPicker periods={PERIODS} period={period} anchor={anchor} end={end} today={today} isCurrent={isCurrent} onChange={change} />
      </div>

      {!data ? (
        <div className="mt-6">
          {loading ? (
            <LoadingCard label="Menyusun laporan…" />
          ) : (
            <ErrorCard title="Laporan belum bisa dimuat." message={error} onRetry={reload} />
          )}
        </div>
      ) : (
        <div className={`transition-opacity ${loading ? 'opacity-60' : ''}`} aria-busy={loading}>
          <ReportBody report={data} />
        </div>
      )}
    </>
  );
}
