/**
 * The CSRF token for a same-origin `fetch` that writes, sent as `X-XSRF-TOKEN`.
 *
 * Read from the `XSRF-TOKEN` cookie, which Laravel renews on every response. The
 * `<meta name="csrf-token">` tag keeps the token of the first page load, so it is
 * refused after somebody signs in without the page reloading.
 */
export function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

  return match ? decodeURIComponent(match[1]) : '';
}
