import { Link } from 'react-router-dom';
import { DeleteIcon, EditIcon } from './icons/index.jsx';

// Edit + Delete as one pill-shaped control (two 44px halves). Edit is a link (editTo) or a button (onEdit).
export default function ManageButtons({ label, editTo, onEdit, onDelete, busy, deleting, small }) {
  const edit = <><span className="seg-icon"><EditIcon size={16} /></span>Edit</>;
  return (
    <div className={`seg${small ? ' seg-small' : ''}`} role="group" aria-label={label}>
      {editTo
        ? <Link className="seg-btn seg-edit" to={editTo}>{edit}</Link>
        : <button type="button" className="seg-btn seg-edit" onClick={onEdit} disabled={busy}>{edit}</button>}
      <button type="button" className="seg-btn seg-delete" onClick={onDelete} disabled={busy || deleting}>
        <span className="seg-icon"><DeleteIcon size={16} /></span>{deleting ? 'Deleting…' : 'Delete'}
      </button>
    </div>
  );
}
