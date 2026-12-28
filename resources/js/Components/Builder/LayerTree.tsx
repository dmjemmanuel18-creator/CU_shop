import { useState } from 'react';
import type { DragEvent } from 'react';
import {
  BLOCK_TYPE_LABELS,
  canRemoveNode,
  displayNameForNode,
  isBuiltinSectionBlock,
  isContainerBlock,
  type BuilderBreakpoint,
  type BuilderNode,
} from '../../lib/storeBuilderTypes';

interface LayerTreeProps {
  nodes: BuilderNode[];
  isHomePage?: boolean;
  selectedNodeId: string | null;
  activeBreakpoint: BuilderBreakpoint;
  onSelectNode: (nodeId: string) => void;
  onMoveOffset: (nodeId: string, offset: -1 | 1) => void;
  onDropMove: (draggedId: string, targetId: string, placement: 'before' | 'after' | 'inside') => void;
  onToggleVisibility: (nodeId: string, breakpoint: BuilderBreakpoint | 'all') => void;
  onToggleLock: (nodeId: string) => void;
  onRename: (nodeId: string, label: string) => void;
  onDuplicate: (nodeId: string) => void;
  onRemove: (nodeId: string) => void;
  onQuickAddInside: (parentId: string) => void;
}

export default function LayerTree({
  nodes,
  isHomePage = true,
  selectedNodeId,
  activeBreakpoint,
  onSelectNode,
  onMoveOffset,
  onDropMove,
  onToggleVisibility,
  onToggleLock,
  onRename,
  onDuplicate,
  onRemove,
  onQuickAddInside,
}: LayerTreeProps) {
  const [collapsed, setCollapsed] = useState<Record<string, boolean>>({});
  const [editingId, setEditingId] = useState<string | null>(null);
  const [editDraft, setEditDraft] = useState('');
  const [draggedId, setDraggedId] = useState<string | null>(null);
  const [dropHint, setDropHint] = useState<{ targetId: string; placement: 'before' | 'after' | 'inside' } | null>(null);

  const toggleCollapse = (id: string) => setCollapsed((prev) => ({ ...prev, [id]: !prev[id] }));

  const handleDragOver = (event: DragEvent<HTMLDivElement>, node: BuilderNode) => {
    if (!draggedId || draggedId === node.id) return;
    event.preventDefault();
    event.stopPropagation();
    const rect = event.currentTarget.getBoundingClientRect();
    const ratio = (event.clientY - rect.top) / Math.max(rect.height, 1);
    let placement: 'before' | 'after' | 'inside' = ratio < 0.35 ? 'before' : 'after';
    if (isContainerBlock(node.type) && ratio >= 0.28 && ratio <= 0.72) {
      placement = 'inside';
    }
    setDropHint({ targetId: node.id, placement });
  };

  const handleDrop = (event: DragEvent<HTMLDivElement>, node: BuilderNode) => {
    event.preventDefault();
    event.stopPropagation();
    if (draggedId && dropHint && dropHint.targetId === node.id) {
      onDropMove(draggedId, node.id, dropHint.placement);
    }
    setDraggedId(null);
    setDropHint(null);
  };

  const renderNode = (node: BuilderNode, depth: number, index: number, siblingCount: number) => {
    const hasChildren = Boolean(node.children && node.children.length > 0);
    const isContainer = isContainerBlock(node.type);
    const isCollapsed = Boolean(collapsed[node.id]);
    const isSelected = selectedNodeId === node.id;
    const isVisibleOnDevice = node.visibility[activeBreakpoint];
    const isHiddenEverywhere = !node.visibility.desktop && !node.visibility.tablet && !node.visibility.mobile;
    const hint = dropHint?.targetId === node.id ? dropHint.placement : null;
    const removable = canRemoveNode(nodes, node.id, isHomePage);

    return (
      <div className="builder-layer-branch" key={node.id}>
        <div
          className={`builder-layer-row${isSelected ? ' is-selected' : ''}${!isVisibleOnDevice ? ' is-dimmed' : ''}${hint ? ` drop-${hint}` : ''}`}
          style={{ paddingLeft: `${8 + depth * 14}px` }}
          draggable={!node.locked}
          onDragStart={(e) => {
            e.stopPropagation();
            setDraggedId(node.id);
            e.dataTransfer.effectAllowed = 'move';
          }}
          onDragOver={(e) => handleDragOver(e, node)}
          onDrop={(e) => handleDrop(e, node)}
          onDragEnd={() => {
            setDraggedId(null);
            setDropHint(null);
          }}
        >
          {isContainer ? (
            <button
              type="button"
              className="builder-layer-caret"
              aria-label={isCollapsed ? 'Expand container' : 'Collapse container'}
              onClick={(e) => {
                e.stopPropagation();
                toggleCollapse(node.id);
              }}
            >
              {hasChildren ? (isCollapsed ? '▸' : '▾') : '·'}
            </button>
          ) : (
            <span className="builder-layer-caret is-leaf" aria-hidden="true">•</span>
          )}

          {editingId === node.id ? (
            <input
              className="builder-layer-rename-input"
              value={editDraft}
              autoFocus
              onChange={(e) => setEditDraft(e.target.value)}
              onBlur={() => {
                onRename(node.id, editDraft);
                setEditingId(null);
              }}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  onRename(node.id, editDraft);
                  setEditingId(null);
                } else if (e.key === 'Escape') {
                  setEditingId(null);
                }
              }}
            />
          ) : (
            <button
              type="button"
              className="builder-layer-select"
              onClick={() => onSelectNode(node.id)}
              onDoubleClick={() => {
                setEditDraft(displayNameForNode(node));
                setEditingId(node.id);
              }}
              title="Click to select, double-click to rename, drag to reorder"
            >
              <b>{displayNameForNode(node)}</b>
              <small>
                {BLOCK_TYPE_LABELS[node.type]}
                {isHiddenEverywhere ? ' · Hidden' : !isVisibleOnDevice ? ` · Hidden on ${activeBreakpoint}` : ''}
              </small>
            </button>
          )}

          <div className="builder-layer-actions">
            {isContainer && !node.locked && (
              <button
                type="button"
                title="Add block inside container"
                aria-label="Add block inside container"
                onClick={(e) => {
                  e.stopPropagation();
                  onQuickAddInside(node.id);
                }}
              >
                ＋
              </button>
            )}
            <button
              type="button"
              disabled={index === 0 || Boolean(node.locked)}
              title="Move up"
              aria-label="Move up"
              onClick={(e) => {
                e.stopPropagation();
                onMoveOffset(node.id, -1);
              }}
            >
              ↑
            </button>
            <button
              type="button"
              disabled={index === siblingCount - 1 || Boolean(node.locked)}
              title="Move down"
              aria-label="Move down"
              onClick={(e) => {
                e.stopPropagation();
                onMoveOffset(node.id, 1);
              }}
            >
              ↓
            </button>
            {!isBuiltinSectionBlock(node.type) && (
              <button
                type="button"
                title="Duplicate block"
                aria-label="Duplicate block"
                onClick={(e) => {
                  e.stopPropagation();
                  onDuplicate(node.id);
                }}
              >
                ⧉
              </button>
            )}
            <button
              type="button"
              title={isVisibleOnDevice ? `Hide on ${activeBreakpoint} (Shift+click for all devices)` : `Show on ${activeBreakpoint}`}
              aria-label="Toggle visibility"
              disabled={isHomePage && node.type === 'catalog'}
              onClick={(e) => {
                e.stopPropagation();
                onToggleVisibility(node.id, e.shiftKey ? 'all' : activeBreakpoint);
              }}
            >
              {isVisibleOnDevice ? '◉' : '○'}
            </button>
            <button
              type="button"
              title={node.locked ? 'Unlock block' : 'Lock block'}
              aria-label={node.locked ? 'Unlock block' : 'Lock block'}
              onClick={(e) => {
                e.stopPropagation();
                onToggleLock(node.id);
              }}
            >
              {node.locked ? '🔒' : '🔓'}
            </button>
            {removable && (
              <button
                type="button"
                className="is-danger"
                title="Delete block"
                aria-label="Delete block"
                onClick={(e) => {
                  e.stopPropagation();
                  onRemove(node.id);
                }}
              >
                ×
              </button>
            )}
          </div>
        </div>

        {hasChildren && !isCollapsed && (
          <div className="builder-layer-children">
            {node.children!.map((child, childIdx) =>
              renderNode(child, depth + 1, childIdx, node.children!.length),
            )}
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="builder-layer-tree" role="tree" aria-label="Page layer tree">
      {nodes.map((node, idx) => renderNode(node, 0, idx, nodes.length))}
    </div>
  );
}
