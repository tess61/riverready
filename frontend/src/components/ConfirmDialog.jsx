import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { DeleteIcon } from './icons/index.jsx';

// Themed replacement for window.confirm. Native <dialog> + showModal() gives a real modal:
// focus stays inside, Escape cancels, the rest of the page is inert, and focus returns afterwards.
function ConfirmDialog({ request, onClose }) {
  const ref = useRef(null);
  const id = useId();

  useEffect(() => {
    const d = ref.current;
    if (request && !d.open) d.showModal(); // focuses the first button: Cancel, the safe choice
    if (!request && d.open) d.close();
  }, [request]);

  return (
    <dialog ref={ref} className="confirm" aria-labelledby={`${id}-t`} aria-describedby={`${id}-m`}
      onCancel={(e) => { e.preventDefault(); onClose(false); }}
      // The body fills the dialog, so a click whose target is the dialog itself landed on the backdrop.
      onClick={(e) => { if (e.target === ref.current) onClose(false); }}>
      {request && (
        <div className="confirm-body">
          <span className="confirm-icon" aria-hidden="true"><DeleteIcon size={26} /></span>
          <h2 id={`${id}-t`}>{request.title}</h2>
          <p id={`${id}-m`}>{request.message}</p>
          <div className="confirm-buttons">
            <button type="button" className="btn" onClick={() => onClose(false)}>Cancel</button>
            <button type="button" className="btn btn-danger-solid" onClick={() => onClose(true)}>
              <DeleteIcon size={18} />{request.confirmLabel || 'Delete'}
            </button>
          </div>
        </div>
      )}
    </dialog>
  );
}

/** const [confirm, dialog] = useConfirm(); ... if (await confirm({ title, message })) { ... }  Render {dialog}. */
export function useConfirm() {
  const [request, setRequest] = useState(null); // { title, message, confirmLabel, resolve } while open
  const confirm = useCallback((opts) => new Promise((resolve) => setRequest({ ...opts, resolve })), []);
  const close = (ok) => { request?.resolve(ok); setRequest(null); };
  return [confirm, <ConfirmDialog request={request} onClose={close} />];
}
