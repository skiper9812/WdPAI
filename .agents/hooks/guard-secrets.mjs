import fs from 'node:fs';
import path from 'node:path';

const ALLOWED_ENV_TEMPLATES = new Set([
  '.env.example',
  '.env.sample',
  '.env.template',
]);

const BLOCKED_EXTENSIONS = new Set([
  '.pem',
  '.key',
  '.p12',
  '.jks',
  '.p8',
  '.pfx',
]);

function readStdinJson() {
  try {
    const raw = fs.readFileSync(0, 'utf8').trim();
    return raw ? JSON.parse(raw) : {};
  } catch {
    return {};
  }
}

function extractTargetPath(payload) {
  const args = payload?.toolCall?.args;
  if (!args || typeof args !== 'object') {
    return '';
  }

  const candidate =
    args.Path ??
    args.path ??
    args.TargetFile ??
    args.AbsolutePath ??
    args.file_path ??
    args.target_file ??
    '';

  return typeof candidate === 'string' ? candidate.trim() : '';
}

function isBlockedSecretPath(targetPath) {
  if (!targetPath) {
    return false;
  }

  const normalized = targetPath.replaceAll('\\', '/');
  const baseName = path.posix.basename(normalized).toLowerCase();

  if (ALLOWED_ENV_TEMPLATES.has(baseName)) {
    return false;
  }

  if (baseName === '.env' || baseName.startsWith('.env.')) {
    return true;
  }

  const ext = path.posix.extname(baseName);
  return BLOCKED_EXTENSIONS.has(ext);
}

const payload = readStdinJson();
const targetPath = extractTargetPath(payload);

if (isBlockedSecretPath(targetPath)) {
  const baseName = path.posix.basename(targetPath.replaceAll('\\', '/'));
  process.stdout.write(
    `${JSON.stringify({
      decision: 'deny',
      reason: `Access to secret/environment file "${baseName}" is blocked by workspace guardrail. Never read or edit real .env files, private keys, or certificates; use .env.example instead.`,
    })}\n`,
  );
  process.exit(0);
}

process.stdout.write(`${JSON.stringify({ decision: 'allow' })}\n`);
