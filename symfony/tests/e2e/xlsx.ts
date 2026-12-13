import { inflateRawSync } from 'node:zlib';

/**
 * Read an .xlsx straight out of a Playwright response.
 *
 * The exports are the shop's documents, so a spec that only checks
 * `Content-Type` proves nothing — the interesting question is "is the shop's name
 * on it, and are the rows the ones on screen?". This unpacks the OOXML by hand
 * (central directory → `xl/worksheets/sheet1.xml` + `xl/sharedStrings.xml`)
 * because the e2e suite deliberately has no runtime dependencies.
 */
export type Sheet = string[][];

/** Every entry of the zip, decompressed (stored or deflated). */
export function unzip(buffer: Buffer): Map<string, Buffer> {
    const entries = new Map<string, Buffer>();
    const eocd = findEocd(buffer);

    if (eocd < 0) {
        throw new Error('not a zip file (no end-of-central-directory record)');
    }

    const count = buffer.readUInt16LE(eocd + 10);
    let at = buffer.readUInt32LE(eocd + 16);

    for (let i = 0; i < count; i++) {
        if (buffer.readUInt32LE(at) !== 0x02014b50) {
            throw new Error('bad central directory entry at ' + at);
        }

        const method = buffer.readUInt16LE(at + 10);
        const compressed = buffer.readUInt32LE(at + 20);
        const nameLength = buffer.readUInt16LE(at + 28);
        const extraLength = buffer.readUInt16LE(at + 30);
        const commentLength = buffer.readUInt16LE(at + 32);
        const localAt = buffer.readUInt32LE(at + 42);
        const name = buffer.toString('utf8', at + 46, at + 46 + nameLength);

        // The data starts after the LOCAL header, whose own name/extra lengths
        // may differ from the central copy.
        const localNameLength = buffer.readUInt16LE(localAt + 26);
        const localExtraLength = buffer.readUInt16LE(localAt + 28);
        const start = localAt + 30 + localNameLength + localExtraLength;
        const raw = buffer.subarray(start, start + compressed);

        entries.set(name, method === 0 ? Buffer.from(raw) : inflateRawSync(raw));

        at += 46 + nameLength + extraLength + commentLength;
    }

    return entries;
}

function findEocd(buffer: Buffer): number {
    const earliest = Math.max(0, buffer.length - 66_000);

    for (let at = buffer.length - 22; at >= earliest; at--) {
        if (buffer.readUInt32LE(at) === 0x06054b50) {
            return at;
        }
    }

    return -1;
}

/** `xl/sharedStrings.xml` → the strings the cells point at, in order. */
export function sharedStrings(xml: string): string[] {
    const found: string[] = [];
    const items = xml.match(/<si>[\s\S]*?<\/si>/g) ?? [];

    for (const item of items) {
        const runs = item.match(/<t[^>]*>([\s\S]*?)<\/t>/g) ?? [];

        found.push(
            runs
                .map((run) => run.replace(/<[^>]+>/g, ''))
                .join('')
                .replace(/&lt;/g, '<')
                .replace(/&gt;/g, '>')
                .replace(/&quot;/g, '"')
                .replace(/&apos;/g, "'")
                .replace(/&amp;/g, '&')
        );
    }

    return found;
}

/** One worksheet → rows of display strings (an empty cell is `''`). */
export function worksheet(xml: string, strings: string[]): Sheet {
    const rows: Sheet = [];
    const rowMatches = xml.match(/<row[^>]*>[\s\S]*?<\/row>/g) ?? [];

    for (const row of rowMatches) {
        const cells: string[] = [];
        // Self-closing first: a styled empty cell (`<c r="B7" s="5"/>`) would
        // otherwise be read as an opening tag and swallow its neighbours.
        const cellMatches = row.match(/<c\b[^>]*\/>|<c\b[^>]*>[\s\S]*?<\/c>/g) ?? [];

        for (const cell of cellMatches) {
            const column = /r="([A-Z]+)\d+"/.exec(cell)?.[1] ?? 'A';
            const index = column.split('').reduce((total, letter) => total * 26 + (letter.charCodeAt(0) - 64), 0) - 1;
            const value = /<v>([\s\S]*?)<\/v>/.exec(cell)?.[1] ?? '';
            const isShared = /t="s"/.test(cell);
            const text = isShared ? (strings[Number(value)] ?? '') : value;

            while (cells.length < index) {
                cells.push('');
            }

            cells[index] = text;
        }

        rows.push(cells);
    }

    return rows;
}

/** The whole first sheet of an .xlsx. */
export function sheet(buffer: Buffer): Sheet {
    const entries = unzip(buffer);
    const strings = sharedStrings(entries.get('xl/sharedStrings.xml')?.toString('utf8') ?? '');
    const first = [...entries.keys()].filter((name) => /^xl\/worksheets\/sheet\d+\.xml$/.test(name)).sort()[0];

    if (!first) {
        throw new Error('workbook has no worksheet');
    }

    return worksheet(entries.get(first)!.toString('utf8'), strings);
}

/** Rows after the heading block, i.e. from the row whose first cell matches. */
export function bodyRows(rows: Sheet, firstHeading: string): Sheet {
    const start = rows.findIndex((row) => row[0] === firstHeading);

    if (start < 0) {
        throw new Error('no row starting with "' + firstHeading + '"');
    }

    return rows.slice(start + 1);
}
