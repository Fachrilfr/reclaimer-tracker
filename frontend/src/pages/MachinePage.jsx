import { useState } from 'react';
import { CircleCheck, LoaderCircle, Wrench } from 'lucide-react';
import { useAuth } from '../auth/AuthContext.jsx';
import { useNotifications } from '../notifications/NotificationContext.jsx';
import { fieldErrorsFrom, useResource } from '../lib/useResource.js';
import { openPicker } from '../lib/datePicker.js';
import { formatDateTime, formatDuration } from '../lib/format.js';
import PageHeader from '../components/PageHeader.jsx';
import Field from '../components/Field.jsx';
import Alert from '../components/Alert.jsx';
import CorrectedBadge from '../components/CorrectedBadge.jsx';
import EmptyState from '../components/EmptyState.jsx';
import { ErrorCard, LoadingCard } from '../components/LoadState.jsx';
import { Table, Td, Th } from '../components/Table.jsx';

function StatusPill({ maintenance }) {
  return maintenance ? (
    <span className="inline-flex items-center gap-1 rounded-full border border-warning-border bg-warning-bg px-2 py-0.5 text-caption font-medium text-warning-fg">
      <Wrench className="h-3.5 w-3.5" aria-hidden="true" />
      Maintenance
    </span>
  ) : (
    <span className="inline-flex items-center gap-1 rounded-full border border-success-border bg-success-bg px-2 py-0.5 text-caption font-medium text-success-fg">
      <CircleCheck className="h-3.5 w-3.5" aria-hidden="true" />
      Beroperasi
    </span>
  );
}

function StatusForm({ maintenance, onDone }) {
  const { request } = useAuth();
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isSaving, setIsSaving] = useState(false);

  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [repair, setRepair] = useState('');
  const [history, setHistory] = useState(false);
  const closing = maintenance && !history;
  const field = closing ? 'note' : 'reason';

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');
    if (history && (!start || !end)) {
      setErrors({ started_at: start ? undefined : 'Isi waktu mulai.', ended_at: end ? undefined : 'Isi waktu selesai.' });
      return;
    }
    if (!reason.trim()) {
      setErrors({
        [field]: closing
          ? 'Tulis catatan perbaikan, misalnya "Seal pompa diganti".'
          : 'Tulis alasan maintenance, misalnya "Pompa vakum bocor".',
      });
      return;
    }
    setIsSaving(true);
    try {
      const response = await request(closing ? '/machine/operating' : '/machine/maintenance', {
        method: 'POST',
        body: closing
          ? { note: reason.trim(), ended_at: end || undefined }
          : { reason: reason.trim(), started_at: start || undefined, ended_at: end || undefined, note: repair || undefined },
      });
      setReason('');
      setStart('');
      setEnd('');
      setRepair('');
      setErrors({});
      onDone(response.message);
    } catch (err) {
      const serverErrors = fieldErrorsFrom(err);
      setErrors(serverErrors);
      if (!Object.keys(serverErrors).length) setFormError(err.message);
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <form onSubmit={handleSubmit} noValidate className="mt-5 space-y-4 border-t border-gray-100 pt-5">
      {maintenance && <label className="flex items-center gap-2">
        <input type="checkbox" checked={history} onChange={(e) => { setHistory(e.target.checked); setErrors({}); setFormError(''); }} />
        Catat perbaikan sebelumnya yang sudah selesai
      </label>}
      <h3 className="text-h3 font-semibold">{closing ? 'Mesin sudah beroperasi' : 'Laporkan maintenance'}</h3>
      <p className="-mt-3 text-body text-gray-600">
        {closing
          ? 'HSE, supervisor, manajemen, dan super admin akan diberi tahu bahwa mesin kembali beroperasi. Input bisa dicatat lagi.'
          : 'Isi waktu kejadian untuk mencatat perbaikan yang baru dilaporkan.'}
      </p>
      {formError && <Alert tone="danger">{formError}</Alert>}
      {!closing && <Field id="started_at" label="Mulai maintenance (WIB)" hint="Kosongkan untuk memakai waktu sekarang." error={errors.started_at}>
        {(props) => <input {...props} type="datetime-local" className="field cursor-pointer" value={start} onChange={(e) => setStart(e.target.value)} onClick={openPicker} />}
      </Field>}
      <Field id="ended_at" label="Selesai maintenance (WIB)" hint={closing ? 'Kosongkan untuk memakai waktu sekarang.' : 'Isi bila perbaikan sudah selesai.'} error={errors.ended_at}>
        {(props) => <input {...props} type="datetime-local" className="field cursor-pointer" value={end} onChange={(e) => setEnd(e.target.value)} onClick={openPicker} />}
      </Field>
      {!closing && end && <Field id="repair" label="Catatan perbaikan" required error={errors.note}>
        {(props) => <input {...props} className="field" value={repair} onChange={(e) => setRepair(e.target.value)} maxLength={255} />}
      </Field>}
      <Field
        id={field}
        label={closing ? 'Catatan perbaikan' : 'Alasan maintenance'}
        required
        error={errors[field]}
      >
        {(props) => (
          <input
            {...props}
            type="text"
            maxLength={255}
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            className="field sm:max-w-xl"
          />
        )}
      </Field>
      <button type="submit" disabled={isSaving} className="btn-primary h-12 w-full px-5 text-body-lg sm:w-auto">
        {isSaving ? (
          <>
            <LoaderCircle className="h-5 w-5 motion-safe:animate-spin" aria-hidden="true" />
            Menyimpan…
          </>
        ) : closing ? (
          'Tandai mesin beroperasi'
        ) : (
          'Laporkan maintenance'
        )}
      </button>
    </form>
  );
}

export default function MachinePage() {
  const { can } = useAuth();
  const notifications = useNotifications();
  const resource = useResource('/machine');
  const [message, setMessage] = useState('');

  const handleDone = async (text) => {
    setMessage(text);
    await Promise.all([resource.reload(), notifications.reload()]);
  };

  const data = resource.data;
  const machine = data?.machine;
  const maintenance = machine?.status === 'maintenance';

  return (
    <>
      <PageHeader
        title="Status mesin"
        description="Laporkan saat mesin reclaimer masuk maintenance atau perbaikan, dan saat mesin kembali beroperasi."
      />

      {!data ? (
        <div className="mt-6">
          {resource.loading ? (
            <LoadingCard label="Memuat status mesin…" />
          ) : (
            <ErrorCard title="Status mesin belum bisa dimuat." message={resource.error} onRetry={resource.reload} />
          )}
        </div>
      ) : (
        <div className="mt-6 space-y-6">
          {message && <Alert tone="success">{message}</Alert>}

          <section aria-labelledby="machine-title" className="card p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <h2 id="machine-title" className="text-h2 font-semibold">
                  {machine.name}
                </h2>
                <p className="font-mono text-body text-gray-600">{machine.code}</p>
              </div>
              <StatusPill maintenance={maintenance} />
            </div>

            {maintenance ? (
              <dl className="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 text-body sm:grid-cols-2">
                <div>
                  <dt className="text-label font-medium text-gray-600">Mulai maintenance</dt>
                  <dd className="text-gray-900">{formatDateTime(machine.maintenance_started_at)}</dd>
                </div>
                <div>
                  <dt className="text-label font-medium text-gray-600">Alasan</dt>
                  <dd className="text-gray-900">{machine.maintenance_reason}</dd>
                </div>
                <div>
                  <dt className="text-label font-medium text-gray-600">Dilaporkan oleh</dt>
                  <dd className="text-gray-900">{machine.maintenance_reported_by ?? '–'}</dd>
                </div>
              </dl>
            ) : (
              <p className="mt-3 text-body text-gray-600">Mesin beroperasi normal. Input reclaimer bisa dicatat.</p>
            )}

            {can('mesin', 'isi') && <StatusForm key={machine.status} maintenance={maintenance} onDone={handleDone} />}
          </section>

          <section aria-labelledby="history-title" className="card">
            <div className="p-4 sm:p-5">
              <h2 id="history-title" className="text-h2 font-semibold">
                Riwayat maintenance
              </h2>
              <p className="mt-1 text-body text-gray-600">Terbaru di atas.</p>
            </div>
            {data.history.length ? (
              <Table caption="Riwayat maintenance mesin">
                <thead>
                  <tr>
                    <Th>Mulai</Th>
                    <Th>Selesai</Th>
                    <Th>Durasi</Th>
                    <Th>Alasan</Th>
                    <Th>Catatan perbaikan</Th>
                  </tr>
                </thead>
                <tbody>
                  {data.history.map((w) => (
                    <tr key={w.id}>
                      <Td className="whitespace-nowrap">
                        {formatDateTime(w.start)}
                        <span className="block text-caption text-gray-600">{w.started_by}</span>
                      </Td>
                      <Td className="whitespace-nowrap">
                        {w.end ? (
                          <>
                            {formatDateTime(w.end)}
                            <span className="block text-caption text-gray-600">{w.ended_by}</span>
                          </>
                        ) : (
                          <StatusPill maintenance />
                        )}
                      </Td>
                      <Td className="whitespace-nowrap">{w.end ? formatDuration(w.duration_minutes) : 'Masih berlangsung'}</Td>
                      <Td className="min-w-[12rem]">
                        {w.reason}
                        <CorrectedBadge correction={w.correction} />
                      </Td>
                      <Td className="min-w-[12rem]">{w.end_note ?? '–'}</Td>
                    </tr>
                  ))}
                </tbody>
              </Table>
            ) : (
              <EmptyState icon={Wrench} title="Belum ada riwayat maintenance.">
                Laporan maintenance akan tercatat di sini beserta durasinya.
              </EmptyState>
            )}
          </section>
        </div>
      )}
    </>
  );
}
