#!/usr/bin/env node
/**
 * Read-only Definition-of-Done verification runner for Portal Mieszkańca DS PK.
 *
 * Runs zero-dependency project checks honestly (reporting PASS / FAIL / SKIPPED):
 *   1. `docker compose config --quiet`
 *   2. `docker compose exec -T php php -l <file>` on modified (or --all) PHP files
 *   3. `node --check <file>` on modified (or --all) JS files in `public/scripts/` & `.agents/`
 *   4. `docker compose exec -T php php bin/check-i18n.php` (PL/EN key & placeholder parity)
 *   5. `database/dump.sql` UTF-8 (no BOM) + LF line-ending hygiene check
 *   6. Optional `--migrations` (`php bin/migrate.php --status`) & `--cron` (`php bin/cron-reservations.php --help`)
 */

import { execFileSync, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(scriptDir, '../..');

const args = new Set(process.argv.slice(2));
if (args.has('--help') || args.has('-h')) {
  process.stdout.write(
    'Usage: node .agents/scripts/verify-dod.mjs [--all] [--migrations] [--cron]\n'
    + '  --all         Lint all tracked PHP & JS files (default: changed files from git status)\n'
    + '  --migrations  Also run `php bin/migrate.php --status` inside Docker php container\n'
    + '  --cron        Also check `php bin/cron-reservations.php --help` inside Docker php container\n',
  );
  process.exit(0);
}

const checkAll = args.has('--all');
const checkMigrations = args.has('--migrations');
const checkCron = args.has('--cron');

const results = [];

function record(name, status, detail) {
  results.push({ name, status, detail });
}

function runProcess(cmd, cmdArgs) {
  const res = spawnSync(cmd, cmdArgs, {
    cwd: rootDir,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  return {
    ok: res.status === 0,
    code: res.status ?? 1,
    stdout: (res.stdout || '').trim(),
    stderr: (res.stderr || '').trim(),
    error: res.error ? String(res.error.message || res.error) : '',
  };
}

function collectFiles() {
  if (checkAll) {
    const out = execFileSync('git', ['ls-files'], { cwd: rootDir, encoding: 'utf8' });
    const tracked = out.split(/\r?\n/).filter(Boolean);
    const untracked = execFileSync(
      'git',
      ['ls-files', '--others', '--exclude-standard'],
      { cwd: rootDir, encoding: 'utf8' },
    )
      .split(/\r?\n/)
      .filter(Boolean);
    return Array.from(new Set([...tracked, ...untracked])).filter((file) =>
      fs.existsSync(path.join(rootDir, file)),
    );
  }

  const porcelain = execFileSync('git', ['status', '--porcelain'], {
    cwd: rootDir,
    encoding: 'utf8',
  });

  const files = [];
  for (const rawLine of porcelain.split(/\r?\n/)) {
    if (!rawLine || rawLine.length < 4) {
      continue;
    }
    const statusCode = rawLine.slice(0, 2);
    if (statusCode.includes('D')) {
      continue;
    }
    let filePath = rawLine.slice(3).trim();
    if (filePath.includes(' -> ')) {
      filePath = filePath.split(' -> ').pop().trim();
    }
    if (filePath.startsWith('"') && filePath.endsWith('"')) {
      filePath = filePath.slice(1, -1);
    }
    const full = path.join(rootDir, filePath);
    if (fs.existsSync(full) && fs.statSync(full).isFile()) {
      files.push(filePath.replaceAll('\\', '/'));
    }
  }
  return files;
}

const candidateFiles = collectFiles();
const phpFiles = candidateFiles.filter(
  (file) =>
    file.endsWith('.php')
    && (file.startsWith('src/')
      || file.startsWith('public/')
      || file.startsWith('bin/')
      || file.startsWith('lang/')
      || file.startsWith('tests/')),
);
const jsFiles = candidateFiles.filter(
  (file) =>
    (file.endsWith('.js') || file.endsWith('.mjs'))
    && (file.startsWith('public/scripts/') || file.startsWith('.agents/')),
);

// 1. Check JS syntax on host Node.js
if (jsFiles.length === 0) {
  record('JS syntax (node --check)', 'SKIPPED', checkAll ? 'No JS files found' : 'No changed JS files');
} else {
  const failures = [];
  for (const file of jsFiles) {
    const res = runProcess(process.execPath, ['--check', file]);
    if (!res.ok) {
      failures.push(`${file}: ${res.stderr || res.stdout || res.error}`);
    }
  }
  if (failures.length === 0) {
    record('JS syntax (node --check)', 'PASS', `${jsFiles.length}/${jsFiles.length} file(s) clean`);
  } else {
    record('JS syntax (node --check)', 'FAIL', failures.join(' | '));
  }
}

// 2. Check database/dump.sql UTF-8 (no BOM) & LF hygiene
const dumpPath = path.join(rootDir, 'database', 'dump.sql');
if (!fs.existsSync(dumpPath)) {
  record('dump.sql encoding hygiene', 'SKIPPED', 'database/dump.sql does not exist');
} else {
  const buf = fs.readFileSync(dumpPath);
  const issues = [];
  let eolNote = 'LF';

  if (buf.length >= 2 && ((buf[0] === 0xff && buf[1] === 0xfe) || (buf[0] === 0xfe && buf[1] === 0xff))) {
    issues.push('UTF-16 BOM detected (use node .agents/scripts/export-dump.mjs instead of PowerShell `>`)');
  } else if (buf.length >= 3 && buf[0] === 0xef && buf[1] === 0xbb && buf[2] === 0xbf) {
    issues.push('UTF-8 BOM detected');
  }
  if (buf.includes(0x00)) {
    issues.push('NUL bytes detected (corrupted UTF-16 or binary file)');
  }

  const headText = buf.subarray(0, 512).toString('utf8');
  if (!headText.includes('PostgreSQL database dump')) {
    issues.push('Missing PostgreSQL dump header');
  }

  if (buf.includes(0x0d)) {
    const eolCheck = runProcess('git', ['ls-files', '--eol', 'database/dump.sql']);
    const dirtyCheck = runProcess('git', ['status', '--porcelain', 'database/dump.sql']);
    const indexIsLf = eolCheck.ok && /\bi\/lf\b/.test(eolCheck.stdout);
    const isClean = dirtyCheck.ok && dirtyCheck.stdout === '';
    if (indexIsLf && isClean) {
      eolNote = 'Git index LF (Windows autocrlf working copy)';
    } else {
      issues.push('CRLF line endings detected in modified dump.sql (run node .agents/scripts/export-dump.mjs)');
    }
  }

  if (issues.length === 0) {
    record('dump.sql encoding hygiene', 'PASS', `UTF-8 without BOM, ${eolNote} (${buf.length} bytes)`);
  } else {
    record('dump.sql encoding hygiene', 'FAIL', issues.join('; '));
  }
}

// 3. Docker Compose config validation
const composeConfig = runProcess('docker', ['compose', 'config', '--quiet']);
if (composeConfig.ok) {
  record('docker compose config', 'PASS', 'Valid compose configuration');
} else {
  const msg = composeConfig.stderr || composeConfig.error || 'docker compose config failed';
  record('docker compose config', 'FAIL', msg);
}

// 4. Probe running Docker `php` container
const phpProbe = runProcess('docker', ['compose', 'exec', '-T', 'php', 'php', '-v']);
const phpAvailable = phpProbe.ok;

if (!phpAvailable) {
  const reason = `Docker php container unavailable (${phpProbe.stderr || phpProbe.error || 'not running'})`;
  record('PHP lint (php -l)', 'SKIPPED', reason);
  record('i18n parity (bin/check-i18n.php)', 'SKIPPED', reason);
  if (checkMigrations) {
    record('Migrations status', 'SKIPPED', reason);
  }
  if (checkCron) {
    record('CRON CLI check', 'SKIPPED', reason);
  }
} else {
  // 4a. PHP lint (batched into a single docker exec call for fast --all runs)
  if (phpFiles.length === 0) {
    record('PHP lint (php -l)', 'SKIPPED', checkAll ? 'No PHP files found' : 'No changed PHP files');
  } else {
    const res = runProcess('docker', [
      'compose',
      'exec',
      '-T',
      'php',
      'sh',
      '-c',
      'failed=0; for f in "$@"; do out=$(php -l "$f" 2>&1) || { printf "%s\\n" "$out"; failed=1; }; done; exit $failed',
      '--',
      ...phpFiles,
    ]);
    if (res.ok) {
      record('PHP lint (php -l)', 'PASS', `${phpFiles.length}/${phpFiles.length} file(s) clean`);
    } else {
      const detail = [res.stdout, res.stderr, res.error].filter(Boolean).join(' | ');
      record('PHP lint (php -l)', 'FAIL', detail);
    }
  }

  // 4b. PL/EN i18n parity check
  const i18nScript = path.join(rootDir, 'bin', 'check-i18n.php');
  if (!fs.existsSync(i18nScript)) {
    record('i18n parity (bin/check-i18n.php)', 'SKIPPED', 'bin/check-i18n.php not found');
  } else {
    const i18nRes = runProcess('docker', ['compose', 'exec', '-T', 'php', 'php', 'bin/check-i18n.php']);
    if (i18nRes.ok) {
      record('i18n parity (bin/check-i18n.php)', 'PASS', i18nRes.stdout);
    } else {
      record('i18n parity (bin/check-i18n.php)', 'FAIL', i18nRes.stderr || i18nRes.stdout);
    }
  }

  // 4c. Optional migrations status
  if (checkMigrations) {
    const migRes = runProcess('docker', ['compose', 'exec', '-T', 'php', 'php', 'bin/migrate.php', '--status']);
    if (migRes.ok) {
      const summary = migRes.stdout.split(/\r?\n/).filter(Boolean).slice(-2).join(' | ');
      record('Migrations status', 'PASS', summary || 'OK');
    } else {
      record('Migrations status', 'FAIL', migRes.stderr || migRes.stdout);
    }
  }

  // 4d. Optional CRON CLI check
  if (checkCron) {
    const cronRes = runProcess('docker', ['compose', 'exec', '-T', 'php', 'php', 'bin/cron-reservations.php', '--help']);
    if (cronRes.ok) {
      record('CRON CLI check', 'PASS', 'bin/cron-reservations.php CLI OK');
    } else {
      record('CRON CLI check', 'FAIL', cronRes.stderr || cronRes.stdout);
    }
  }
}

// Print summary report
let failedCount = 0;
let skippedCount = 0;
process.stdout.write('\n=== Portal DoD Verification Report ===\n');
for (const r of results) {
  if (r.status === 'FAIL') failedCount++;
  if (r.status === 'SKIPPED') skippedCount++;
  process.stdout.write(`[${r.status.padEnd(7)}] ${r.name}: ${r.detail}\n`);
}

const verdict = failedCount > 0 ? 'BLOCKED' : skippedCount > 0 ? 'PARTIAL' : 'GREEN';
process.stdout.write(`\nVerdict: ${verdict} (${failedCount} failed, ${skippedCount} skipped)\n`);
process.exit(failedCount > 0 ? 1 : 0);
