export interface AssetTile {
  id: number;
  type: string;
  filename: string;
  path: string;
  size: number;
  mimetype: string | null;
  thumbnail: string | null;
  width?: number;
  height?: number;
  modificationDate: number;
  extension: string;
}

export interface AssetFolder {
  id: number;
  name: string;
  path: string;
  hasChildren: boolean;
}

export interface AssetPage {
  assets: AssetTile[];
  total: number;
  folder: { id: number; path: string; crumbs: { id: number; name: string }[] };
  canUpload: boolean;
  types: string[];
  storage: Storage;
  chunkSize: number;
  maxUploadMb: number;
}

export type Storage = 'local' | 's3' | 'azure' | 'other';

export type MetaValue = string | boolean | null;

/** One metadata field: a predefined definition or an entry already on the asset. */
export interface MetaField {
  name: string;
  type: string;
  editable: boolean;
  localized: boolean;
  group: string | null;
  description: string | null;
  options: string[];
  /** language ('' for all languages) => value */
  values: Record<string, MetaValue>;
}

/** What a save sends: {name: {language: value}}; an empty value removes the entry. */
export type MetadataInput = Record<string, Record<string, MetaValue>>;

export interface Tag {
  id: number;
  name: string;
  path: string;
}

export interface Version {
  id: number;
  date: number;
  user: string | null;
  note: string | null;
  public: boolean;
}

export interface Thumbnail {
  name: string;
  description: string | null;
  group: string | null;
  url: string;
}

export interface AssetDetail extends AssetTile {
  preview: string | null;
  creationDate: number;
  parentId: number;
  folder: string;
  versionCount: number;
  dimensions?: { width: number; height: number };
  publicUrl: string;
  storage: Storage;
  metadata: MetaField[];
  embedded: Record<string, string>;
  tags: Tag[];
  thumbnails: Thumbnail[];
  versions: Version[];
  usage: { total: number; items: { id: number; type: string; path: string; className: string | null }[] };
  permissions: { rename: boolean; move: boolean; edit: boolean; delete: boolean };
}

export interface ListParams {
  folder: number;
  q: string;
  type: string;
  sort: 'name' | 'date' | 'type';
  desc: boolean;
}
