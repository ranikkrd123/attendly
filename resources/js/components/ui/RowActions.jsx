import { ArchiveFill, ArrowCounterclockwise, EyeFill, PencilFill, TrashFill } from 'react-bootstrap-icons';

/**
 * Compact icon action group for table rows. Any handler left undefined hides
 * that action.
 */
export default function RowActions({ onView, onEdit, onArchive, archived = false, onDelete, deleteDisabled = false, deleteTitle }) {
    return (
        <div className="row-actions">
            {onView && (
                <button type="button" className="icon-action view" title="View" onClick={onView}>
                    <EyeFill size={15} />
                </button>
            )}
            {onEdit && (
                <button type="button" className="icon-action edit" title="Edit" onClick={onEdit}>
                    <PencilFill size={14} />
                </button>
            )}
            {onArchive && (
                <button type="button" className="icon-action delete" title={archived ? 'Restore' : 'Archive'} onClick={onArchive}>
                    {archived ? <ArrowCounterclockwise size={15} /> : <ArchiveFill size={14} />}
                </button>
            )}
            {onDelete && (
                <button
                    type="button"
                    className="icon-action delete"
                    title={deleteTitle || 'Delete'}
                    onClick={onDelete}
                    disabled={deleteDisabled}
                >
                    <TrashFill size={14} />
                </button>
            )}
        </div>
    );
}
