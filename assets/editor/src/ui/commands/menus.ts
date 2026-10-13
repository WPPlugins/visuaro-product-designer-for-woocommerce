import type { MenuGroup } from './CommandRegistry';

export type MenuItem = string | '-' | { labelKey: string; items: MenuItem[] };

export interface MenuDefinition {
  id: MenuGroup;
  labelKey: string;
  items: MenuItem[];
}

/** Menu bar layout. Strings are command ids, '-' is a separator, objects are submenus. */
export const MENUS: MenuDefinition[] = [
  { id: 'file', labelKey: 'menuFile', items: ['file.new', 'file.open', '-', 'file.save', 'file.saveCopy', '-', 'file.place', { labelKey: 'menuExport', items: ['file.downloadPreview', 'file.downloadArtwork'] }, '-', 'file.preflight', '-', 'file.cart', 'file.close'] },
  { id: 'edit', labelKey: 'menuEdit', items: ['edit.undo', 'edit.redo', '-', 'edit.cut', 'edit.copy', 'edit.paste', 'edit.pasteInPlace', 'edit.duplicate', 'edit.delete', '-', 'edit.palette', 'edit.shortcuts'] },
  { id: 'object', labelKey: 'menuObject', items: [{ labelKey: 'menuArrange', items: ['object.front', 'object.forward', 'object.backward', 'object.back'] }, { labelKey: 'menuAlign', items: ['object.alignLeft', 'object.alignCenterH', 'object.alignRight', '-', 'object.alignTop', 'object.alignCenterV', 'object.alignBottom', '-', 'object.distributeH', 'object.distributeV'] }, { labelKey: 'menuTransform', items: ['object.flipH', 'object.flipV', '-', 'object.rotateCw', 'object.rotateCcw', 'object.resetRotation', '-', 'object.fit', 'object.fitSafe'] }, '-', 'object.group', 'object.ungroup', '-', 'object.lock', 'object.hide', '-', 'object.replaceImage'] },
  { id: 'type', labelKey: 'menuType', items: ['type.add', '-', 'type.bold', 'type.italic', 'type.underline', 'type.uppercase', '-', 'type.left', 'type.center', 'type.right', 'type.justify', '-', 'type.bigger', 'type.smaller'] },
  { id: 'select', labelKey: 'menuSelect', items: ['select.all', 'select.none', '-', 'select.next', 'select.prev'] },
  { id: 'view', labelKey: 'menuView', items: ['view.zoomIn', 'view.zoomOut', 'view.fit', 'view.actual', 'view.selection', '-', 'view.mockup', 'view.printGuides', '-', 'view.rulers', 'view.grid', 'view.snap', { labelKey: 'menuGuides', items: ['view.guides', 'view.lockGuides', 'view.clearGuides'] }, '-', 'view.panels', 'view.fullscreen', { labelKey: 'menuTheme', items: ['view.themeDark', 'view.themeLight', 'view.themeAuto'] }] },
  { id: 'window', labelKey: 'menuWindow', items: ['window.properties', 'window.layers', 'window.history', 'window.color', 'window.navigator', '-', 'window.library', 'window.reset'] },
  { id: 'help', labelKey: 'menuHelp', items: ['edit.shortcuts', 'help.tips', 'help.about'] },
];

/** Canvas context menu for a selection, and for empty canvas. */
export const CONTEXT_SELECTION: MenuItem[] = ['edit.cut', 'edit.copy', 'edit.paste', 'edit.duplicate', '-', { labelKey: 'menuArrange', items: ['object.front', 'object.forward', 'object.backward', 'object.back'] }, { labelKey: 'menuAlign', items: ['object.alignLeft', 'object.alignCenterH', 'object.alignRight', '-', 'object.alignTop', 'object.alignCenterV', 'object.alignBottom'] }, { labelKey: 'menuTransform', items: ['object.flipH', 'object.flipV', 'object.rotateCw', 'object.rotateCcw', 'object.fit'] }, '-', 'object.group', 'object.ungroup', 'object.lock', 'object.hide', 'object.replaceImage', '-', 'edit.delete'];
export const CONTEXT_CANVAS: MenuItem[] = ['edit.paste', 'file.place', 'type.add', '-', 'select.all', '-', 'view.fit', 'view.actual', 'view.rulers', 'view.grid', 'view.clearGuides'];
