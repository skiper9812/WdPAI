#!/usr/bin/env node
/**
 * Safe cross-platform PostgreSQL 18 dump exporter for Portal Mieszkańca DS PK.
 *
 * Runs `pg_dump` inside the Docker `db` service and writes `database/dump.sql`
 * directly as UTF-8 (without BOM) with LF line endings, avoiding Windows
 * PowerShell `>` UTF-16LE / CRLF encoding corruption.
 */

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(scriptDir, '../..');
const defaultOutput = path.join(rootDir, 'database', 'dump.sql');

const args = process.argv.slice(2);
let outputPath = defaultOutput;

for (const arg of args) {
  if (arg === '--help' || arg === '-h') {
    process.stdout.write(
      'Usage: node .agents/scripts/export-dump.mjs [--output=database/dump.sql]\n'
      + 'Exports PostgreSQL 18 schema + data from the Docker `db` service as UTF-8 (no BOM) LF.\n',
    );
    process.exit(0);
  }

  if (arg.startsWith('--output=')) {
    const rawTarget = arg.slice('--output='.length).trim();
    if (!rawTarget) {
      process.stderr.write('[export-dump] Error: --output requires a non-empty path.\n');
      process.exit(2);
    }
    outputPath = path.resolve(rootDir, rawTarget);
    continue;
  }

  process.stderr.write(`[export-dump] Unknown argument: ${arg}\n`);
  process.exit(2);
}

// Keep output strictly inside the repository workspace.
const relativeOut = path.relative(rootDir, outputPath);
if (relativeOut.startsWith('..') || path.isAbsolute(relativeOut)) {
  process.stderr.write('[export-dump] Error: output path must stay inside the repository root.\n');
  process.exit(2);
}

try {
  const rawBuffer = execFileSync(
    'docker',
    [
      'compose',
      'exec',
      '-T',
      'db',
      'sh',
      '-c',
      'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner --no-privileges --encoding=UTF8',
    ],
    {
      cwd: rootDir,
      maxBuffer: 64 * 1024 * 1024,
      stdio: ['ignore', 'pipe', 'pipe'],
    },
  );

  let text = rawBuffer.toString('utf8');
  if (text.startsWith('\uFEFF')) {
    text = text.slice(1);
  }
  text = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n');

  if (!text.includes('PostgreSQL database dump')) {
    process.stderr.write('[export-dump] Error: output does not look like a valid PostgreSQL dump.\n');
    process.exit(1);
  }

  if (!text.endsWith('\n')) {
    text += '\n';
  }

  fs.mkdirSync(path.dirname(outputPath), { recursive: true });
  fs.writeFileSync(outputPath, Buffer.from(text, 'utf8'));

  const lineCount = text.split('\n').length - 1;
  const byteSize = Buffer.byteLength(text, 'utf8');
  process.stdout.write(
    `[export-dump] OK -> ${relativeOut.replaceAll('\\', '/')} (${lineCount} lines, ${byteSize} bytes, UTF-8 without BOM, LF)\n`,
  );
} catch (error) {
  const stderr = error?.stderr ? String(error.stderr).trim() : String(error?.message || error);
  process.stderr.write(`[export-dump] FAILED: ${stderr}\n`);
  process.exit(1);
}
