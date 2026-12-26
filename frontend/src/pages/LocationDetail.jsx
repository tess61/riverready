import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api } from '../api/client.js';
import { useApi } from '../hooks/useApi.js';
import { useTitle } from '../hooks/useTitle.js';
import { ErrorNotice, Loading } from '../components/Feedback.jsx';
import ActionList from '../components/ActionList.jsx';
import ReadingPanel from '../components/ReadingPanel.jsx';
import ManageButtons from '../components/ManageButtons.jsx';
import { useConfirm } from '../components/ConfirmDialog.jsx';
import { ArrowLeftIcon, PinIcon } from '../components/icons/index.jsx';

// One call to /overview gives stored info + actions + live EA data.
export default function LocationDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { data, loading, error, reload } = useApi((s) => api.getOverview(id, s), [id]);
  const [deleting, setDeleting] = useState(false);
  const [delError, setDelError] = useState(null);
  const [confirm, confirmDialog] = useConfirm();
  useTitle(data?.location?.name || 'Location');

  async function remove() {
    const ok = await confirm({
      title: 'Delete this location?',
      message: <><strong>{data.location.name}</strong> and all its preparedness actions will be deleted. This cannot be undone.</>,
      confirmLabel: 'Delete location',
    });
    if (!ok) return;
    setDeleting(true); setDelError(null);
    try { await api.deleteLocation(id); navigate('/', { replace: true }); }
    catch (e) { setDelError(e); setDeleting(false); }
  }

  if (loading && !data) return <Loading label="Loading location…" skeleton="detail" />;
  if (error) return <ErrorNotice error={error} onRetry={reload} title={error.status === 404 ? 'Location not found' : 'Could not load this location'} />;
  const { location: l, actions, external } = data;

  return (
    <>
      <p><Link to="/" className="back-link"><ArrowLeftIcon size={18} />My locations</Link></p>
      <div className="page-head">
        <div>
          <h1>{l.name}</h1>
          {(l.river_name || l.town || l.station_label) && <p className="lede"><PinIcon size={18} />{[l.river_name, l.town || l.station_label].filter(Boolean).join(' at ')}</p>}
        </div>
        <ManageButtons label={`Manage ${l.name}`} editTo={`/locations/${l.id}/edit`} onDelete={remove} deleting={deleting} />
      </div>
      {delError && <ErrorNotice error={delError} title="Could not delete" />}
      {confirmDialog}

      <div className="detail-grid">
        <ReadingPanel external={external} onRetry={reload} />

        <ActionList locationId={l.id} initial={actions} />

        <section className="panel panel-info" aria-labelledby="info-h">
          <h2 id="info-h">Saved details</h2>
          <dl className="details">
            <dt>Station</dt><dd>{l.station_label || '—'} ({l.station_reference})</dd>
            <dt>River</dt><dd>{l.river_name || '—'}</dd>
            <dt>Town</dt><dd>{l.town || '—'}</dd>
            <dt>Your risk note</dt><dd>{l.risk_note || '—'}</dd>
            <dt>Notes</dt><dd className="pre">{l.notes || '—'}</dd>
          </dl>
        </section>
      </div>
    </>
  );
}
