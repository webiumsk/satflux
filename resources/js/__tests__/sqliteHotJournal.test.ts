import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { allowHotJournalRollback } from '../../../vite/sqliteHotJournal';

const library = readFileSync('node_modules/@evolu/sqlite-wasm/sqlite-wasm/jswasm/sqlite3-bundler-friendly.mjs', 'utf8');

describe('rollback of an interrupted local database write', () => {
  it('changes only the reserved lock answer of the installed library', () => {
    const patched = allowHotJournalRollback(library);
    expect(patched).toHaveLength(library.length);
    expect(patched).not.toContain('wasm.poke32(pOut, 1);');
    expect(patched.replace('wasm.poke32(pOut, 0);', 'wasm.poke32(pOut, 1);')).toBe(library);
  });

  it('fails the build when the library changes', () => {
    expect(() => allowHotJournalRollback('xCheckReservedLock: () => 0')).toThrow('The bundled SQLite changed');
    expect(() => allowHotJournalRollback(library + library)).toThrow('The bundled SQLite changed');
  });
});
