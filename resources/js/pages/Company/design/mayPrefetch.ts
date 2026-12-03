/*
 * Which menu links are safe to fetch before the click. Opening the inbox marks
 * a conversation as read on the server, so that one waits until it is asked for.
 */
export const mayPrefetch = (href: string): boolean => !/\/(conversations|logout)\b/.test(href);
