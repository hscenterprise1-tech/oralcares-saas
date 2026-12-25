export interface CompanyTokens {
  palette: Record<string, any>;
  color: Record<string, string>;
  status: Record<'success' | 'warning' | 'danger', { fg: string; bg: string; border: string; solid: string }>;
  font: Record<'sans' | 'display' | 'mono', string[]>;
  fontSize: Record<string, [string, string]>;
  fontWeight: Record<string, number>;
  letterSpacing: Record<string, string>;
  spacing: Record<string, string>;
  radius: Record<string, string>;
  shadow: Record<string, string>;
  zIndex: Record<string, number>;
  motion: Record<string, string>;
  breakpoints: Record<string, string>;
  icon: Record<string, string>;
}

export function resolveTokens(raw: unknown): CompanyTokens;
