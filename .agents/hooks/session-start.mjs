import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const fallbackRoot = path.resolve(scriptDir, '../..');

function readStdinJson() {
  try {
    const raw = fs.readFileSync(0, 'utf8').trim();
    return raw ? JSON.parse(raw) : {};
  } catch {
    return {};
  }
}

function resolveRootDir(payload) {
  const candidates = [
    Array.isArray(payload.workspacePaths) ? payload.workspacePaths[0] : null,
    typeof payload.cwd === 'string' ? payload.cwd : null,
    fallbackRoot,
  ];

  for (const candidate of candidates) {
    if (candidate && fs.existsSync(candidate)) {
      return path.resolve(candidate);
    }
  }

  return fallbackRoot;
}

function runGit(rootDir, args) {
  try {
    return execFileSync('git', args, {
      cwd: rootDir,
      encoding: 'utf8',
      stdio: ['ignore', 'pipe', 'ignore'],
    }).trim();
  } catch {
    return '';
  }
}

function extractCurrentState(content) {
  const lines = content.split(/\r?\n/);
  const startIndex = lines.findIndex((line) => /^##\s+Current state\s*$/i.test(line.trim()));
  if (startIndex === -1) {
    return '';
  }

  const stateLines = [];
  for (let i = startIndex + 1; i < lines.length; i += 1) {
    if (/^##\s+/.test(lines[i])) {
      break;
    }
    const trimmed = lines[i].trim();
    if (/^~~.*~~/.test(trimmed)) {
      continue;
    }
    stateLines.push(lines[i]);
  }

  return stateLines.join('\n').trim();
}

function loadSectionStates(rootDir) {
  const sectionsDir = path.join(rootDir, 'docs', 'sections');
  if (!fs.existsSync(sectionsDir)) {
    return [];
  }

  const entries = fs.readdirSync(sectionsDir, { withFileTypes: true });
  const results = [];

  for (const entry of entries) {
    if (!entry.isDirectory()) {
      continue;
    }

    const sectionPath = path.join(sectionsDir, entry.name);
    const todoFiles = fs
      .readdirSync(sectionPath)
      .filter((file) => file.endsWith('_todo.md'))
      .sort();

    for (const todoFile of todoFiles) {
      const fullPath = path.join(sectionPath, todoFile);
      const content = fs.readFileSync(fullPath, 'utf8');
      const currentState = extractCurrentState(content);
      results.push({
        section: entry.name,
        file: path.relative(rootDir, fullPath).replaceAll('\\', '/'),
        currentState: currentState || '(no "## Current state" section found)',
      });
    }
  }

  return results.sort((a, b) => a.section.localeCompare(b.section));
}

function matchesBranch(branch, item) {
  if (!branch) {
    return false;
  }

  const lowerBranch = branch.toLowerCase();
  if (lowerBranch.includes(item.section.toLowerCase())) {
    return true;
  }

  const taskIdMatch = branch.match(/\b([A-Za-z]{2,8}-\d+)\b/);
  if (taskIdMatch) {
    const taskPattern = new RegExp(`\\b${taskIdMatch[1]}(?!\\d)`, 'i');
    return taskPattern.test(item.currentState);
  }

  return false;
}

const payload = readStdinJson();
const rootDir = resolveRootDir(payload);
const branch = runGit(rootDir, ['branch', '--show-current']);
const porcelain = runGit(rootDir, ['status', '--porcelain']);
const dirtyCount = porcelain ? porcelain.split(/\r?\n/).filter(Boolean).length : 0;
const states = loadSectionStates(rootDir);

const lines = [];
lines.push(
  `[CONTINUITY] Branch: ${branch || '(detached or unknown)'} | Uncommitted entries: ${dirtyCount}`,
);

if (states.length === 0) {
  lines.push(
    '[CONTINUITY] No section todo files found in docs/sections/*/*_todo.md yet (create them in Phase 2).',
  );
} else {
  const matched = states.filter((item) => matchesBranch(branch, item));
  const others = states.filter((item) => !matched.includes(item));

  if (matched.length > 0) {
    lines.push('\nActive section(s) matching current branch:');
    for (const item of matched) {
      lines.push(`\n### ${item.section} (${item.file})`);
      lines.push(item.currentState);
    }
  }

  if (others.length > 0) {
    lines.push(matched.length > 0 ? '\nOther sections:' : '\nSection states:');
    for (const item of others) {
      const summary = item.currentState.replace(/\s+/g, ' ').trim();
      const shortSummary = summary.length > 180 ? `${summary.slice(0, 177)}...` : summary;
      lines.push(`- ${item.section} (${item.file}): ${shortSummary}`);
    }
  }
}

const output = {
  injectSteps: [
    {
      systemMessage: {
        systemMessage: lines.join('\n'),
      },
    },
  ],
};

process.stdout.write(`${JSON.stringify(output)}\n`);
