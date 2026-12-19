// Runs Vitest from the canonical-case working directory.
//
// Windows paths are case-insensitive but Node's module cache is not. Started
// from a lower-case `d:` directory (some terminals and editors do this),
// Vitest's runner and the test files load two different copies of `vitest`,
// and every `describe` fails with "Cannot read properties of undefined
// (reading 'config')". Fixing the case inside vite.config.ts is too late:
// Vitest has already loaded by then.
import { spawnSync } from 'node:child_process';
import { realpathSync } from 'node:fs';
import { join } from 'node:path';
import process from 'node:process';

const cwd = realpathSync.native(process.cwd());
const cli = join(cwd, 'node_modules', 'vitest', 'vitest.mjs');
const result = spawnSync(process.execPath, [cli, ...process.argv.slice(2)], {
    cwd,
    stdio: 'inherit',
});

process.exit(result.status ?? 1);
