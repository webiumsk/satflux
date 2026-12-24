import type { Plugin } from 'vite';

/**
 * SQLite rolls an interrupted transaction back when the database is opened again, unless it is told that
 * another connection is still writing. The OPFS pool of the bundled SQLite 3.50 always says so. Closing or
 * reloading a page during a large write then left the invoicing database "malformed" for good, although its
 * journal was intact. No other connection can hold that lock here: one worker owns the database (Web Lock and
 * exclusive file handles), and Evolu opens a single connection in it, once, at init. A second connection in
 * that worker would make this unsafe. Later SQLite versions report the real state; drop this with that upgrade.
 */
const MODULE = /@evolu\/sqlite-wasm\/sqlite-wasm\/jswasm\/sqlite3-bundler-friendly\.mjs$/;
const ALWAYS_RESERVED = 'wasm.poke32(pOut, 1);';

export function allowHotJournalRollback(code: string): string {
    const parts = code.split(ALWAYS_RESERVED);
    const method = parts[0]?.lastIndexOf('xCheckReservedLock:') ?? -1;
    if (parts.length !== 2 || method < 0 || parts[0]!.length - method > 250) {
        throw new Error('The bundled SQLite changed: check whether vite/sqliteHotJournal.ts is still needed.');
    }
    return parts.join('wasm.poke32(pOut, 0);');
}

export function sqliteHotJournal(): Plugin {
    return {
        name: 'sqlite-hot-journal',
        transform(code, id) {
            return MODULE.test(id.split('?')[0]!) ? { code: allowHotJournalRollback(code), map: null } : null;
        },
    };
}
