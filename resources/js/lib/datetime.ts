/**
 * A date and time in the given (property) time zone, e.g. "Nov 26, 2026, 2:30 PM".
 */
export function formatTimestamp(iso: string, timeZone: string): string {
    return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(iso));
}
