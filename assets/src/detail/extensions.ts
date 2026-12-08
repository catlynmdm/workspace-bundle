import type { ComponentType } from 'react';
import type { DetailPayload } from '../api/types';

export interface DetailExtensionProps {
  payload: DetailPayload;
  /** Reload the object after the extension changed it. */
  refresh: () => void;
}

export interface DetailExtension {
  /** "header" renders next to the page actions, "panel" below the sections. */
  slot: 'header' | 'panel';
  component: ComponentType<DetailExtensionProps>;
  /** Limit to some classes; all classes when left out. */
  classes?: string[];
}

const extensions = new Map<string, DetailExtension>();

export function registerDetailExtension(name: string, extension: DetailExtension): void {
  extensions.set(name, extension);
}

export function detailExtensions(slot: DetailExtension['slot'], className: string): [string, DetailExtension][] {
  return [...extensions].filter(([, e]) => e.slot === slot && (!e.classes || e.classes.includes(className)));
}
