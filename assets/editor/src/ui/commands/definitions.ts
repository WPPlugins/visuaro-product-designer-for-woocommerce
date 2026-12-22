import type { Editor } from '../Editor';
import type { EditorCommand } from './CommandRegistry';
import type { ToolId } from '../../core/state/Workspace';
import type { ShapeKind } from '../../types/document';
import { first } from '../extensions';
import { inkFor } from '../../core/ink';

/** Every menu, shortcut and palette action in the studio. */
export function studioCommands(e: Editor): EditorCommand[] {
  const t = e.t;
  const a = e.studio;
  const ws = e.workspace;
  const sel = (): boolean => e.store.selection.length > 0;
  const multi = (): boolean => e.store.selection.length > 1;
  const text = (): boolean => a.selectedText().length > 0;
  const tool = (id: ToolId, keys: string, label: string, icon: string): EditorCommand => ({ id: `tool.${id}`, group: 'window', label, keys, icon, hidden: true, run: () => e.setTool(id), checked: () => ws.s.tool === id });
  const shapeKinds: ShapeKind[] = ['rect', 'ellipse', 'triangle', 'polygon', 'star', 'heart', 'arrow', 'line'];
  return [
    // File
    { id: 'file.new', group: 'file', label: t('newDesign'), run: () => a.newDesign() },
    { id: 'file.open', group: 'file', label: t('myDesigns'), keys: 'Mod+O', run: () => e.dialogs.myDesigns() },
    { id: 'file.save', group: 'file', label: t('save'), keys: 'Mod+S', global: true, icon: 'save', run: () => void e.save('saved') },
    { id: 'file.saveCopy', group: 'file', label: t('saveCopy'), keys: 'Mod+Shift+S', global: true, run: () => a.saveCopy() },
    { id: 'file.place', group: 'file', label: t('placeImage'), keys: 'Mod+Shift+P', icon: 'image', run: () => a.pickFiles(true, (files) => void a.uploadAndPlace(files)), enabled: () => e.config.config.settings.allow_uploads !== false },
    { id: 'file.downloadPreview', group: 'file', label: t('downloadPreview'), run: () => void a.download(true) },
    { id: 'file.downloadArtwork', group: 'file', label: t('downloadArtwork'), run: () => void a.download(false) },
    { id: 'file.preflight', group: 'file', label: t('preflight'), icon: 'check', run: () => e.openPanel('preflight') },
    { id: 'file.cart', group: 'file', label: first((x) => x.primaryLabel?.(e)) ?? (e.bootstrap.cartKey ? t('updateCart') : t('addToCart')), keys: 'Mod+Enter', global: true, icon: 'cart', run: () => void e.addToCart() },
    { id: 'file.close', group: 'file', label: t('close'), run: () => e.close(), enabled: () => e.canClose() },
    // Edit
    { id: 'edit.undo', group: 'edit', label: t('undo'), keys: 'Mod+Z', icon: 'undo', run: () => e.store.undo(), enabled: () => e.store.canUndo() },
    { id: 'edit.redo', group: 'edit', label: t('redo'), keys: 'Mod+Shift+Z|Mod+Y', icon: 'redo', run: () => e.store.redo(), enabled: () => e.store.canRedo() },
    { id: 'edit.cut', group: 'edit', label: t('cut'), keys: 'Mod+X', run: () => a.cut(), enabled: sel },
    { id: 'edit.copy', group: 'edit', label: t('copy'), keys: 'Mod+C', icon: 'copy', run: () => void a.copy(), enabled: sel },
    { id: 'edit.paste', group: 'edit', label: t('paste'), keys: 'Mod+V', run: () => a.paste(false), enabled: () => a.canPaste() },
    { id: 'edit.pasteInPlace', group: 'edit', label: t('pasteInPlace'), keys: 'Mod+Shift+V', run: () => a.paste(true), enabled: () => a.canPaste() },
    { id: 'edit.duplicate', group: 'edit', label: t('duplicate'), keys: 'Mod+J|Mod+D', icon: 'copy', run: () => e.duplicateSelected(), enabled: sel },
    { id: 'edit.delete', group: 'edit', label: t('delete'), keys: 'Delete|Backspace', icon: 'trash', run: () => e.removeSelected(), enabled: sel },
    { id: 'edit.palette', group: 'edit', label: t('commandPalette'), keys: 'Mod+K', icon: 'search', run: () => e.showPalette() },
    { id: 'edit.shortcuts', group: 'help', label: t('shortcuts'), keys: 'Mod+/', run: () => e.dialogs.shortcuts() },
    // Select
    { id: 'select.all', group: 'select', label: t('selectAll'), keys: 'Mod+A', run: () => a.selectAll() },
    { id: 'select.none', group: 'select', label: t('deselect'), keys: 'Mod+Shift+A|Escape', run: () => { e.store.select([]); e.closeLibrary(); } },
    { id: 'select.next', group: 'select', label: t('selectNext'), keys: 'Alt+]', run: () => a.selectSibling(1) },
    { id: 'select.prev', group: 'select', label: t('selectPrevious'), keys: 'Alt+[', run: () => a.selectSibling(-1) },
    // Object
    { id: 'object.group', group: 'object', label: t('group'), keys: 'Mod+G', run: () => a.group(), enabled: multi },
    { id: 'object.ungroup', group: 'object', label: t('ungroup'), keys: 'Mod+Shift+G', run: () => a.ungroup(), enabled: () => a.canUngroup() },
    { id: 'object.front', group: 'object', label: t('bringToFront'), keys: 'Mod+Shift+]', run: () => a.arrange('front'), enabled: sel },
    { id: 'object.forward', group: 'object', label: t('bringForward'), keys: 'Mod+]', icon: 'up', run: () => a.arrange('forward'), enabled: sel },
    { id: 'object.backward', group: 'object', label: t('sendBackward'), keys: 'Mod+[', icon: 'down', run: () => a.arrange('backward'), enabled: sel },
    { id: 'object.back', group: 'object', label: t('sendToBack'), keys: 'Mod+Shift+[', run: () => a.arrange('back'), enabled: sel },
    { id: 'object.alignLeft', group: 'object', label: t('alignLeft'), icon: 'alignLeftEdge', run: () => e.alignMultiple('left'), enabled: sel },
    { id: 'object.alignCenterH', group: 'object', label: t('centerH'), icon: 'centerH', run: () => e.alignMultiple('centerH'), enabled: sel },
    { id: 'object.alignRight', group: 'object', label: t('alignRight'), icon: 'alignRightEdge', run: () => e.alignMultiple('right'), enabled: sel },
    { id: 'object.alignTop', group: 'object', label: t('alignTop'), icon: 'alignTopEdge', run: () => e.alignMultiple('top'), enabled: sel },
    { id: 'object.alignCenterV', group: 'object', label: t('centerV'), icon: 'centerV', run: () => e.alignMultiple('centerV'), enabled: sel },
    { id: 'object.alignBottom', group: 'object', label: t('alignBottom'), icon: 'alignBottomEdge', run: () => e.alignMultiple('bottom'), enabled: sel },
    { id: 'object.distributeH', group: 'object', label: t('distributeH'), icon: 'distributeH', run: () => e.alignMultiple('distributeH'), enabled: () => e.store.selection.length > 2 },
    { id: 'object.distributeV', group: 'object', label: t('distributeV'), icon: 'distributeV', run: () => e.alignMultiple('distributeV'), enabled: () => e.store.selection.length > 2 },
    { id: 'object.flipH', group: 'object', label: t('flipH'), keys: 'Shift+H', icon: 'flipH', run: () => a.flip('x'), enabled: sel },
    { id: 'object.flipV', group: 'object', label: t('flipV'), keys: 'Shift+V', icon: 'flipV', run: () => a.flip('y'), enabled: sel },
    { id: 'object.rotateCw', group: 'object', label: t('rotateCw'), icon: 'rotateCw', run: () => a.rotateBy(90), enabled: sel },
    { id: 'object.rotateCcw', group: 'object', label: t('rotateCcw'), icon: 'rotateCcw', run: () => a.rotateBy(-90), enabled: sel },
    { id: 'object.resetRotation', group: 'object', label: t('resetRotation'), run: () => a.rotateBy(0), enabled: sel },
    { id: 'object.fit', group: 'object', label: t('fitArea'), run: () => e.alignSelected('fit'), enabled: sel },
    { id: 'object.fitSafe', group: 'object', label: t('fitSafe'), run: () => e.alignSelected('fitSafe'), enabled: sel },
    { id: 'object.lock', group: 'object', label: t('lockToggle'), keys: 'Mod+L', icon: 'lock', run: () => a.toggleLock(), enabled: sel },
    { id: 'object.hide', group: 'object', label: t('hideToggle'), keys: 'Mod+,', icon: 'eyeOff', run: () => a.toggleHidden(), enabled: sel },
    { id: 'object.replaceImage', group: 'object', label: t('replaceImage'), icon: 'image', run: () => a.replaceImage(), enabled: () => e.config.config.settings.allow_uploads !== false && e.store.selectedLayers().some((l) => l.type === 'image') },
    // Type
    { id: 'type.add', group: 'type', label: t('addTextLayer'), icon: 'text', run: () => e.setTool('text') },
    { id: 'type.bold', group: 'type', label: t('bold'), keys: 'Mod+B', icon: 'bold', run: () => a.toggleText('bold'), enabled: text },
    { id: 'type.italic', group: 'type', label: t('italic'), keys: 'Mod+I', icon: 'italic', run: () => a.toggleText('italic'), enabled: text },
    { id: 'type.underline', group: 'type', label: t('underline'), keys: 'Mod+U', icon: 'underline', run: () => a.toggleText('underline'), enabled: text },
    { id: 'type.uppercase', group: 'type', label: t('uppercase'), keys: 'Mod+Shift+K', run: () => a.toggleText('uppercase'), enabled: text },
    { id: 'type.left', group: 'type', label: t('textLeft'), keys: 'Mod+Shift+L', icon: 'alignLeft', run: () => a.alignText('left'), enabled: text },
    { id: 'type.center', group: 'type', label: t('textCenter'), keys: 'Mod+Shift+C', icon: 'alignCenter', run: () => a.alignText('center'), enabled: text },
    { id: 'type.right', group: 'type', label: t('textRight'), keys: 'Mod+Shift+R', icon: 'alignRight', run: () => a.alignText('right'), enabled: text },
    { id: 'type.justify', group: 'type', label: t('textJustify'), keys: 'Mod+Shift+J', run: () => a.alignText('justify'), enabled: text },
    { id: 'type.bigger', group: 'type', label: t('fontBigger'), keys: 'Mod+Shift+.', run: () => a.fontStep(1), enabled: text },
    { id: 'type.smaller', group: 'type', label: t('fontSmaller'), keys: 'Mod+Shift+,', run: () => a.fontStep(-1), enabled: text },
    // View
    { id: 'view.zoomIn', group: 'view', label: t('zoomIn'), keys: 'Mod+=|Mod++', icon: 'zoomIn', global: true, run: () => e.zoomBy(1.25) },
    { id: 'view.zoomOut', group: 'view', label: t('zoomOut'), keys: 'Mod+-', icon: 'zoomOut', global: true, run: () => e.zoomBy(0.8) },
    { id: 'view.fit', group: 'view', label: t('fit'), keys: 'Mod+0', icon: 'fit', run: () => e.fitViewport() },
    { id: 'view.actual', group: 'view', label: t('actualSize'), keys: 'Mod+1', run: () => a.zoomActual() },
    { id: 'view.selection', group: 'view', label: t('zoomSelection'), keys: 'Mod+2', run: () => a.zoomToSelection(), enabled: sel },
    { id: 'view.rulers', group: 'view', label: t('rulers'), keys: 'Mod+R', run: () => ws.toggle('rulers'), checked: () => ws.s.rulers },
    { id: 'view.grid', group: 'view', label: t('grid'), keys: "Mod+'", icon: 'grid', run: () => ws.toggle('grid'), checked: () => ws.s.grid },
    { id: 'view.guides', group: 'view', label: t('showGuides'), keys: 'Mod+;', run: () => ws.toggle('userGuides'), checked: () => ws.s.userGuides },
    { id: 'view.lockGuides', group: 'view', label: t('lockGuides'), keys: 'Mod+Alt+;', run: () => ws.toggle('guidesLocked'), checked: () => ws.s.guidesLocked },
    { id: 'view.clearGuides', group: 'view', label: t('clearGuides'), run: () => a.clearGuides(), enabled: () => ws.guidesFor(e.store.activeViewId).length > 0 },
    { id: 'view.snap', group: 'view', label: t('snap'), keys: 'Mod+Shift+;', run: () => ws.toggle('snap'), checked: () => ws.s.snap },
    { id: 'view.printGuides', group: 'view', label: t('printGuides'), run: () => ws.toggle('printGuides'), checked: () => ws.s.printGuides },
    { id: 'view.mockup', group: 'view', label: t('showProduct'), keys: 'Mod+Shift+M', run: () => ws.toggle('showMockup'), checked: () => ws.s.showMockup },
    { id: 'view.fullscreen', group: 'view', label: t('fullscreen'), keys: 'F', run: () => a.toggleFullscreen() },
    { id: 'view.panels', group: 'view', label: t('togglePanels'), keys: 'Tab', run: () => ws.toggle('panelsHidden'), checked: () => !ws.s.panelsHidden },
    { id: 'view.themeDark', group: 'view', label: t('themeDark'), run: () => ws.set({ theme: 'dark' }), checked: () => ws.s.theme === 'dark' },
    { id: 'view.themeLight', group: 'view', label: t('themeLight'), run: () => ws.set({ theme: 'light' }), checked: () => ws.s.theme === 'light' },
    { id: 'view.themeAuto', group: 'view', label: t('themeAuto'), run: () => ws.set({ theme: 'auto' }), checked: () => ws.s.theme === 'auto' },
    // Window
    { id: 'window.properties', group: 'window', label: t('properties'), run: () => e.openPanel('properties') },
    { id: 'window.layers', group: 'window', label: t('layers'), keys: 'F7', icon: 'layers', run: () => e.openPanel('layers') },
    { id: 'window.history', group: 'window', label: t('history'), run: () => e.openPanel('history') },
    { id: 'window.color', group: 'window', label: t('color'), keys: 'F6', run: () => e.openPanel('color') },
    { id: 'window.navigator', group: 'window', label: t('navigator'), run: () => e.openPanel('navigator') },
    { id: 'window.library', group: 'window', label: t('library'), keys: 'Mod+Shift+E', run: () => e.openPanel(e.activePanel ? null : 'text') },
    { id: 'window.reset', group: 'window', label: t('resetWorkspace'), run: () => ws.resetLayout() },
    // Help
    { id: 'help.tips', group: 'help', label: t('tips'), run: () => e.dialogs.tips() },
    { id: 'help.about', group: 'help', label: t('about'), run: () => e.dialogs.about() },
    // Tools
    tool('select', 'V', t('toolSelect'), 'cursor'),
    tool('hand', 'H', t('toolHand'), 'hand'),
    tool('zoom', 'Z', t('toolZoom'), 'zoomIn'),
    tool('text', 'T', t('toolText'), 'text'),
    tool('shape', 'U', t('toolShape'), 'shapes'),
    tool('pen', 'P', t('toolPen'), 'pen'),
    tool('brush', 'B', t('toolBrush'), 'brush'),
    tool('eyedropper', 'I', t('toolEyedropper'), 'eyedropper'),
    { id: 'tool.cycleShape', group: 'window', label: t('toolShape'), keys: 'Shift+U', hidden: true, run: () => { const i = shapeKinds.indexOf(ws.s.shapeKind); ws.set({ shapeKind: shapeKinds[(i + 1) % shapeKinds.length]! }); e.setTool('shape'); } },
    { id: 'color.swap', group: 'window', label: t('swapColors'), keys: 'X', hidden: true, run: () => ws.swapColors() },
    { id: 'color.reset', group: 'window', label: t('defaultColors'), keys: 'D', hidden: true, run: () => ws.set({ foreground: inkFor(e.colorway), background: '#ffffff' }) },
    { id: 'nudge.left', group: 'object', label: t('gestureNudge'), keys: 'ArrowLeft|Shift+ArrowLeft', hidden: true, run: () => undefined },
  ];
}
