import { useState } from 'react';
import { formatDateTime } from '../../lib/format';
import type { BuilderRevisionItem } from '../../lib/storeBuilderTypes';

interface RevisionHistoryModalProps {
  revisions: BuilderRevisionItem[];
  hasUnpublishedChanges: boolean;
  busy: boolean;
  onCreateCheckpoint: (label: string) => Promise<void>;
  onRestoreRevision: (revisionId: number) => Promise<void>;
  onDiscardDraft: () => Promise<void>;
  onClose: () => void;
}

export default function RevisionHistoryModal({
  revisions,
  hasUnpublishedChanges,
  busy,
  onCreateCheckpoint,
  onRestoreRevision,
  onDiscardDraft,
  onClose,
}: RevisionHistoryModalProps) {
  const [label, setLabel] = useState('');

  return (
    <div className="builder-palette-modal-backdrop" onClick={onClose}>
      <div
        className="builder-revisions-modal"
        role="dialog"
        aria-modal="true"
        aria-label="Design version history"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="builder-palette-head">
          <div>
            <small>VERSION HISTORY &amp; CHECKPOINTS</small>
            <h3>Snapshots &amp; Rollback</h3>
          </div>
          <button type="button" className="builder-modal-close" aria-label="Close version history" onClick={onClose}>
            ×
          </button>
        </div>

        <div className="builder-revisions-checkpoint-bar">
          <input
            value={label}
            maxLength={120}
            placeholder="Name a checkpoint (e.g. Before exam sale redesign)"
            onChange={(e) => setLabel(e.target.value)}
          />
          <button
            type="button"
            className="shop-editor-publish-button"
            disabled={busy || !label.trim()}
            onClick={async () => {
              await onCreateCheckpoint(label.trim());
              setLabel('');
            }}
          >
            Save checkpoint
          </button>
        </div>

        {hasUnpublishedChanges && (
          <div className="builder-revisions-discard-banner">
            <div>
              <strong>You have unpublished draft edits</strong>
              <small>Want to abandon your current draft and snap back to your live published design?</small>
            </div>
            <button type="button" className="shop-editor-danger-button" disabled={busy} onClick={() => void onDiscardDraft()}>
              Reset to published
            </button>
          </div>
        )}

        <div className="builder-revisions-list">
          {revisions.length === 0 ? (
            <p className="shop-editor-field-note">
              Every time you click Publish (or save a named checkpoint above), a snapshot appears here so you can restore it in one click.
            </p>
          ) : (
            revisions.map((rev) => (
              <div className="builder-revision-row" key={rev.id}>
                <div>
                  <strong>{rev.label}</strong>
                  <small>
                    {rev.isPublished ? 'Published live' : 'Draft checkpoint'}
                    {rev.createdAt ? ` · ${formatDateTime(rev.createdAt)}` : ''}
                  </small>
                </div>
                <button
                  type="button"
                  className="builder-v2-draft-btn"
                  disabled={busy}
                  onClick={async () => {
                    await onRestoreRevision(rev.id);
                    onClose();
                  }}
                >
                  Restore to draft
                </button>
              </div>
            ))
          )}
        </div>
      </div>
    </div>
  );
}
