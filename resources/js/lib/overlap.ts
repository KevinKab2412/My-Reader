function words(text: string): string[] {
    return text
        .toLowerCase()
        .replace(/[’']/g, '')
        .split(/[^\p{L}\p{N}]+/u)
        .filter(Boolean);
}

function phrases(list: string[], size: number): Set<string> {
    const result = new Set<string>();

    for (let i = 0; i + size <= list.length; i++) {
        result.add(list.slice(i, i + size).join(' '));
    }

    return result;
}

/**
 * Whether "in my words" text mostly repeats the passage it's about: most of its three-word runs
 * appear in the passage too. A plain text check, so it costs nothing and needs no AI.
 */
export function isMostlyQuoted(mine: string, passage: string): boolean {
    const own = words(mine);

    if (own.length < 6) {
        return false;
    }

    const theirs = phrases(words(passage), 3);
    const runs = [...phrases(own, 3)];
    const copied = runs.filter((run) => theirs.has(run)).length;

    return copied / runs.length >= 0.6;
}
