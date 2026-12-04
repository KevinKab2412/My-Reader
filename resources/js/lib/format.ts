const relative = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });

/**
 * A short, human date: "3 hours ago", "yesterday", or "12 Mar 2025" for older dates.
 */
export function formatDate(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const date = new Date(iso);
    const seconds = (date.getTime() - Date.now()) / 1000;
    const elapsed = Math.abs(seconds);

    if (elapsed < 60) {
        return 'just now';
    }

    if (elapsed < 3600) {
        return relative.format(Math.round(seconds / 60), 'minute');
    }

    if (elapsed < 86400) {
        return relative.format(Math.round(seconds / 3600), 'hour');
    }

    if (elapsed < 7 * 86400) {
        return relative.format(Math.round(seconds / 86400), 'day');
    }

    return date.toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export function readingTime(words: number | null): string {
    if (!words) {
        return '';
    }

    return `${Math.max(1, Math.round(words / 230))} min read`;
}

export function formatTimestamp(seconds: number): string {
    const whole = Math.floor(seconds);
    const h = Math.floor(whole / 3600);
    const m = Math.floor((whole % 3600) / 60);
    const s = String(whole % 60).padStart(2, '0');

    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

export type CaptureAge = { label: string; detail: string; overdue: boolean };

/**
 * How long a fleeting note has waited. Captures should be processed within a day or two, so
 * anything two or more days old is overdue.
 */
export function captureAge(iso: string, now: Date = new Date()): CaptureAge {
    const date = new Date(iso);
    const time = date
        .toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })
        .toLowerCase();
    const startOfDay = (d: Date) =>
        new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
    const days = Math.round((startOfDay(now) - startOfDay(date)) / 86400000);
    const minutes = Math.max(
        0,
        Math.floor((now.getTime() - date.getTime()) / 60000),
    );

    if (days >= 2) {
        return { label: `${days} days`, detail: 'overdue', overdue: true };
    }

    if (days === 1) {
        return { label: 'Yesterday', detail: time, overdue: false };
    }

    if (minutes < 60) {
        return {
            label: minutes < 1 ? 'Just now' : `${minutes}m ago`,
            detail: time,
            overdue: false,
        };
    }

    if (minutes < 180) {
        return {
            label: `${Math.floor(minutes / 60)}h ago`,
            detail: time,
            overdue: false,
        };
    }

    return { label: 'Today', detail: time, overdue: false };
}
