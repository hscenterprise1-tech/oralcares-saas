/* The document and consent payloads, as `Patient360Sections` and `ConsentService` send them. */

export type DocumentRow = {
  id: number;
  name: string;
  category: string;
  date: string | null;
  uploaded_by: string | null;
  source: string;
  file_type: string;
  size: number | null;
  is_xray?: boolean;
  teeth?: number[];
  status: string;
  preview_url: string | null;
  download_url: string | null;
  remove_mode: 'direct' | 'request' | null;
};

export type ConsentRow = {
  id: number;
  type: string;
  version: string | null;
  status: string;
  method: string | null;
  captured_by: string | null;
  captured_at: string | null;
  revoked_at: string | null;
  revocation_reason: string | null;
};

export type ConsentsPayload = { data: ConsentRow[]; options: { key: string; label: string; version: string | null; text: string | null }[]; methods: string[]; can_manage: boolean };
