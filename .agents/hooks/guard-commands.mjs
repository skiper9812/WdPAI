import fs from 'node:fs';

function readStdinJson() {
  try {
    const raw = fs.readFileSync(0, 'utf8').trim();
    return raw ? JSON.parse(raw) : {};
  } catch {
    return {};
  }
}

function extractCommandLine(payload) {
  const args = payload?.toolCall?.args;
  if (!args || typeof args !== 'object') {
    return '';
  }

  const candidate = args.CommandLine ?? args.commandLine ?? args.command ?? '';
  return typeof candidate === 'string' ? candidate.trim() : '';
}

function emit(decision, reason) {
  const response = reason ? { decision, reason } : { decision };
  process.stdout.write(`${JSON.stringify(response)}\n`);
  process.exit(0);
}

function isPureSafeGitCheck(command) {
  return /^\s*git(?:\s+(?:-C\s+(?:"[^"]+"|'[^']+'|\S+)|--no-pager))*\s+(?:check-ignore|status|ls-files)\b[^;&|]*$/i.test(
    command,
  );
}

function referencesBlockedSecret(command) {
  if (isPureSafeGitCheck(command)) {
    return false;
  }

  // Block dumping host environment variables directly.
  if (/(?:\bprintenv\b|\b(?:Get-ChildItem|dir|ls|gci)\s+Env:)/i.test(command)) {
    return true;
  }

  // Block references to private keys or certificates.
  if (/(?:^|[\s"'`=:(/\\])[^\s"'`;|&>]*\.(?:pem|key|p12|jks|p8|pfx)(?=$|[\s"'`;|&>)])/i.test(command)) {
    return true;
  }

  // Match .env or .env.<suffix>, allowing only .env.example / .env.sample / .env.template.
  const envMatches = command.match(
    /(?:^|[\s"'`=:(/\\])(?:\.env(?:\.[a-z0-9_-]+)?)(?=$|[\s"'`;|&>)])/gi,
  );
  if (!envMatches) {
    return false;
  }

  const allowed = new Set(['.env.example', '.env.sample', '.env.template']);
  return envMatches.some((raw) => {
    const token = raw.replace(/^[\s"'`=:(/\\]+/, '').toLowerCase();
    return !allowed.has(token);
  });
}

function checkGitWriteCommand(command) {
  // Match git invocations across command chains (;, |, &&, ||).
  const gitPattern =
    /\bgit\b(?:\s+(?:-C\s+(?:"[^"]+"|'[^']+'|\S+)|-c\s+\S+|--no-pager|--git-dir(?:=\S+|\s+\S+)|--work-tree(?:=\S+|\s+\S+)))*\s+([a-z-]+)([^\r\n;&|]*)/gi;

  const blockedSubcommands = new Set([
    'commit',
    'push',
    'merge',
    'rebase',
    'switch',
    'checkout',
    'reset',
    'cherry-pick',
    'revert',
    'am',
    'apply',
    'stash',
    'clean',
  ]);

  let match;
  while ((match = gitPattern.exec(command)) !== null) {
    const subcommand = match[1].toLowerCase();
    const rest = match[2] ?? '';

    if (subcommand === 'merge' && /\s--squash\b/i.test(rest)) {
      return 'Squashing commits is prohibited by WdPAI course rules. Propose a standard PR with "Create a merge commit" instead.';
    }

    if (subcommand === 'rebase' && /\s(?:-i|--interactive)\b/i.test(rest)) {
      return 'Interactive rebase / squashing commits is prohibited by WdPAI course rules.';
    }

    if (blockedSubcommands.has(subcommand)) {
      return `Git write command "git ${subcommand}" is reserved for the repository owner (AGENTS.md). Propose exact git commands for the owner to run instead.`;
    }

    if (subcommand === 'branch') {
      const hasMutationFlag = /\s(?:-[dDmMcC]|--delete|--move|--copy)\b/.test(rest);
      const isReadOnlyFlagOnly = /^\s*(?:-(?:a|r|v|vv)|--all|--remotes|--list|--show-current|--contains\b.*|--merged\b.*|--no-merged\b.*)?\s*$/i.test(
        rest,
      );
      if (hasMutationFlag || !isReadOnlyFlagOnly) {
        return 'Creating, renaming, or deleting Git branches is reserved for the repository owner (AGENTS.md). Propose exact git commands instead.';
      }
    }

    if (subcommand === 'tag' && !/^\s*(?:-l|--list)?\s*$/i.test(rest)) {
      return 'Creating or deleting Git tags is reserved for the repository owner (AGENTS.md).';
    }
  }

  return null;
}

function checkDestructiveCommand(command) {
  if (/\bdocker\s+compose\b[^\r\n]*\bdown\b[^\r\n]*(?:\s-v\b|\s--volumes\b)/i.test(command)) {
    return 'Destructive "docker compose down -v" removes database volumes. Explicit owner confirmation is required.';
  }

  if (/\bdocker\s+(?:volume\s+(?:rm|prune)|system\s+prune)\b/i.test(command)) {
    return 'Destructive Docker volume/system cleanup requires explicit owner confirmation.';
  }

  if (/\b(?:DROP\s+(?:TABLE|DATABASE|SCHEMA)|TRUNCATE\s+(?:TABLE\s+)?[a-z_])/i.test(command)) {
    return 'Destructive SQL statement (DROP/TRUNCATE) requires explicit owner confirmation (AGENTS.md).';
  }

  return null;
}

const payload = readStdinJson();
const command = extractCommandLine(payload);

if (!command) {
  emit('allow');
}

if (referencesBlockedSecret(command)) {
  emit(
    'deny',
    'Blocked shell command attempting to read or expose .env secrets, private keys, or host environment dumps. Use .env.example instead.',
  );
}

const gitBlockReason = checkGitWriteCommand(command);
if (gitBlockReason) {
  emit('deny', gitBlockReason);
}

const destructiveReason = checkDestructiveCommand(command);
if (destructiveReason) {
  emit('force_ask', destructiveReason);
}

emit('allow');
