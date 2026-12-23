#!/usr/bin/env node
/**
 * Static structural & security verification for the WordPress plugin in this Node.js container
 * (where `php` CLI is not installed).
 *
 * NOTE: This does NOT replace native `php -l` syntax checking or PHPUnit/runtime WordPress testing.
 * Run on any PHP 8.1+ host before deployment:
 *   find wordpress/wp-content/plugins/clinic-management-system -name '*.php' -exec php -l {} +
 *   php wordpress/wp-content/plugins/clinic-management-system/tests/security-logic-test.php
 */

import fs from 'node:fs';
import path from 'node:path';

const REPO_ROOT = process.cwd();
const PLUGIN_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'plugins', 'clinic-management-system');
const SCHEMA_PHP = path.join(PLUGIN_ROOT, 'includes', 'Database', 'Schema.php');
const UP_SQL = path.join(PLUGIN_ROOT, 'migrations', '0001_initial_schema.up.sql');
const DOWN_SQL = path.join(PLUGIN_ROOT, 'migrations', '0001_initial_schema.down.sql');

const INFINITYFREE_MAX_PHP_BYTES = 1024 * 1024; // 1 MB
const INFINITYFREE_INODE_LIMIT = 30000;

let passed = 0;
let failed = 0;
const warnings = [];

function check(label, ok, detail = '') {
  if (ok) {
    passed++;
    console.log(`  [PASS] ${label}`);
  } else {
    failed++;
    console.error(`  [FAIL] ${label}${detail ? ` — ${detail}` : ''}`);
  }
}

function warn(msg) {
  warnings.push(msg);
  console.warn(`  [WARN] ${msg}`);
}

function walkFiles(dir, out = []) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      walkFiles(full, out);
    } else if (entry.isFile()) {
      out.push(full);
    }
  }
  return out;
}

/**
 * String- and comment-aware delimiter balance checker for PHP files.
 * Handles single/double quotes (with backslash escapes), line comments (//, #), and block comments.
 */
function checkPhpDelimiters(src) {
  const stack = [];
  const pairs = { '{': '}', '(': ')', '[': ']' };
  const closeToOpen = { '}': '{', ')': '(', ']': '[' };
  let i = 0;
  let line = 1;
  let inSingle = false;
  let inDouble = false;
  let inLineComment = false;
  let inBlockComment = false;
  let inHeredoc = null;

  while (i < src.length) {
    const ch = src[i];
    const next = src[i + 1] ?? '';

    if (ch === '\n') {
      line++;
      if (inLineComment) inLineComment = false;
      if (inHeredoc) {
        const lineEnd = src.indexOf('\n', i + 1);
        const rawLine = (lineEnd === -1 ? src.slice(i + 1) : src.slice(i + 1, lineEnd)).trim();
        if (rawLine === inHeredoc || rawLine === `${inHeredoc};`) {
          inHeredoc = null;
          i = lineEnd === -1 ? src.length : lineEnd;
          continue;
        }
      }
      i++;
      continue;
    }

    if (inHeredoc) {
      i++;
      continue;
    }
    if (inLineComment) {
      i++;
      continue;
    }
    if (inBlockComment) {
      if (ch === '*' && next === '/') {
        inBlockComment = false;
        i += 2;
        continue;
      }
      i++;
      continue;
    }
    if (inSingle) {
      if (ch === '\\') {
        if (next === '\n') line++;
        i += 2;
        continue;
      }
      if (ch === "'") inSingle = false;
      i++;
      continue;
    }
    if (inDouble) {
      if (ch === '\\') {
        if (next === '\n') line++;
        i += 2;
        continue;
      }
      if (ch === '"') inDouble = false;
      i++;
      continue;
    }

    // Comments
    if (ch === '/' && next === '/') {
      inLineComment = true;
      i += 2;
      continue;
    }
    if (ch === '#' && next !== '[') {
      inLineComment = true;
      i++;
      continue;
    }
    if (ch === '/' && next === '*') {
      inBlockComment = true;
      i += 2;
      continue;
    }
    // Heredoc/Nowdoc start
    if (ch === '<' && next === '<' && src[i + 2] === '<') {
      const m = src.slice(i + 3).match(/^[ \t]*['"]?([A-Za-z_][A-Za-z0-9_]*)['"]?\r?\n/);
      if (m) {
        inHeredoc = m[1];
        i += 3 + m[0].length - 1;
        continue;
      }
    }
    if (ch === "'") {
      inSingle = true;
      i++;
      continue;
    }
    if (ch === '"') {
      inDouble = true;
      i++;
      continue;
    }
    if (pairs[ch]) {
      stack.push({ ch, line });
    } else if (closeToOpen[ch]) {
      const top = stack.pop();
      if (!top || top.ch !== closeToOpen[ch]) {
        return { ok: false, error: `Mismatched '${ch}' at line ${line}` };
      }
    }
    i++;
  }

  if (inSingle || inDouble || inBlockComment || inHeredoc) {
    return { ok: false, error: 'Unterminated string, comment, or heredoc at EOF' };
  }
  if (stack.length > 0) {
    const top = stack[stack.length - 1];
    return { ok: false, error: `Unclosed '${top.ch}' opened at line ${top.line}` };
  }
  return { ok: true };
}

function stripComments(src) {
  return src
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/(^|\s)\/\/.*$/gm, '$1');
}

console.log('=== WordPress Plugin Static & Security Verification ===\n');

// 1. Inventory & InfinityFree hosting limits
console.log('[1] File inventory & InfinityFree limits');
const allFiles = walkFiles(PLUGIN_ROOT);
const phpFiles = allFiles.filter((f) => f.endsWith('.php'));
const totalBytes = allFiles.reduce((acc, f) => acc + fs.statSync(f).size, 0);

check('Plugin directory contains PHP files', phpFiles.length > 20, `found ${phpFiles.length}`);
check('File count far below InfinityFree 30,000 inode cap', allFiles.length < 500, `count=${allFiles.length}`);
check('All PHP files under 1 MB InfinityFree limit', phpFiles.every((f) => fs.statSync(f).size < INFINITYFREE_MAX_PHP_BYTES));
console.log(`     Total plugin files: ${allFiles.length} (${phpFiles.length} PHP), ${(totalBytes / 1024).toFixed(1)} KB`);

// 2. PHP file structure & delimiter balance
console.log('\n[2] PHP file structure, ABSPATH guards & delimiter balance');
let headerOk = true;
let guardOk = true;
let balanceOk = true;
const headerIssues = [];
const guardIssues = [];
const balanceIssues = [];

for (const file of phpFiles) {
  const rel = path.relative(PLUGIN_ROOT, file);
  const src = fs.readFileSync(file, 'utf8');
  if (!src.startsWith('<?php')) {
    headerOk = false;
    headerIssues.push(rel);
  }
  const isTest = rel.startsWith('tests' + path.sep);
  const isUninstall = rel === 'uninstall.php';
  if (!isTest && !isUninstall && !src.includes("defined('ABSPATH')")) {
    guardOk = false;
    guardIssues.push(rel);
  }
  if (isUninstall && !src.includes("defined('WP_UNINSTALL_PLUGIN')")) {
    guardOk = false;
    guardIssues.push(`${rel} (missing WP_UNINSTALL_PLUGIN guard)`);
  }
  const bal = checkPhpDelimiters(src);
  if (!bal.ok) {
    balanceOk = false;
    balanceIssues.push(`${rel}: ${bal.error}`);
  }
}

check('Every PHP file starts with <?php', headerOk, headerIssues.join(', '));
check('Every non-test PHP file has ABSPATH / WP_UNINSTALL_PLUGIN guard', guardOk, guardIssues.join(', '));
check('Every PHP file has balanced {}, (), [] and closed strings/comments', balanceOk, balanceIssues.join('; '));

// 3. Forbidden / dangerous patterns scan (comments stripped)
console.log('\n[3] Forbidden & unsafe patterns scan');
const forbidden = [
  { name: 'eval()', rx: /\beval\s*\(/ },
  { name: 'exec()', rx: /\bexec\s*\(/ },
  { name: 'shell_exec()', rx: /\bshell_exec\s*\(/ },
  { name: 'system()', rx: /\bsystem\s*\(/ },
  { name: 'passthru()', rx: /\bpassthru\s*\(/ },
  { name: 'unserialize()', rx: /\bunserialize\s*\(/ },
  { name: 'mysql_query()', rx: /\bmysql_query\s*\(/ },
  { name: 'setInterval() polling', rx: /\bsetInterval\s*\(/ },
  { name: 'WebSocket usage', rx: /\bWebSocket\b/ },
  { name: 'PHP mail() (disabled on InfinityFree)', rx: /(?<![A-Za-z0-9_>])mail\s*\(/ },
  { name: 'WP manage_options clinical coupling', rx: /manage_options/ },
  { name: 'Hardcoded DATABASE_URL / GEMINI_API_KEY', rx: /\b(DATABASE_URL|GEMINI_API_KEY)\b/ },
  { name: 'create_function()', rx: /\bcreate_function\s*\(/ },
];

for (const rule of forbidden) {
  const hits = [];
  for (const file of phpFiles) {
    const rel = path.relative(PLUGIN_ROOT, file);
    if (rel.startsWith('tests' + path.sep)) continue;
    const codeOnly = stripComments(fs.readFileSync(file, 'utf8'));
    if (rule.rx.test(codeOnly)) {
      hits.push(rel);
    }
  }
  check(`No ${rule.name}`, hits.length === 0, hits.join(', '));
}

// 4. Schema reconciliation symmetry (Schema.php vs .up.sql vs .down.sql)
console.log('\n[4] 24-table schema symmetry across Schema.php, .up.sql, and .down.sql');
const schemaSrc = fs.readFileSync(SCHEMA_PHP, 'utf8');
const upSrc = fs.readFileSync(UP_SQL, 'utf8');
const downSrc = fs.readFileSync(DOWN_SQL, 'utf8');

const schemaTables = [...new Set([...schemaSrc.matchAll(/'([a-z0-9_]+)'\s*=>\s*"CREATE TABLE/g)].map((m) => m[1]))].sort();
const upTables = [...new Set([...upSrc.matchAll(/CREATE TABLE IF NOT EXISTS `\{\{PREFIX\}\}([a-z0-9_]+)`/g)].map((m) => m[1]))].sort();
const downTables = [...new Set([...downSrc.matchAll(/DROP TABLE IF EXISTS `\{\{PREFIX\}\}([a-z0-9_]+)`/g)].map((m) => m[1]))].sort();

check('Schema.php defines exactly 24 custom tables', schemaTables.length === 24, `got ${schemaTables.length}: ${schemaTables.join(', ')}`);
check('0001_initial_schema.up.sql defines exact same 24 tables', JSON.stringify(schemaTables) === JSON.stringify(upTables),
  `diff up-only=${upTables.filter((t) => !schemaTables.includes(t)).join(',')} schema-only=${schemaTables.filter((t) => !upTables.includes(t)).join(',')}`);
check('0001_initial_schema.down.sql drops exact same 24 tables', JSON.stringify(schemaTables) === JSON.stringify(downTables),
  `diff down-only=${downTables.filter((t) => !schemaTables.includes(t)).join(',')} schema-only=${schemaTables.filter((t) => !downTables.includes(t)).join(',')}`);

// Check InnoDB + utf8mb4
check('up.sql uses InnoDB and utf8mb4_unicode_ci on all tables',
  (upSrc.match(/ENGINE=InnoDB/g) || []).length === 24 && (upSrc.match(/COLLATE=utf8mb4_unicode_ci/g) || []).length === 24);

// 5. Key security invariants across domain services
console.log('\n[5] Domain security invariants');
const rolesSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Security', 'Roles.php'), 'utf8');
const storageSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Security', 'StorageGuard.php'), 'utf8');
const attSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Attachments', 'AttachmentService.php'), 'utf8');
const apptSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Appointments', 'AppointmentService.php'), 'utf8');
const msgSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Messaging', 'MessagingService.php'), 'utf8');
const consentSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Modules', 'Consents', 'ConsentService.php'), 'utf8');
const configSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Core', 'Config.php'), 'utf8');
const pluginSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Plugin.php'), 'utf8');
const uninstallSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'uninstall.php'), 'utf8');
const reconPath = path.join(REPO_ROOT, 'wordpress', 'SCHEMA_RECONCILIATION.md');

check('Roles decouples built-in WP administrator (returns none)', /return\s+'none';/.test(rolesSrc) && !/in_array\('administrator'/.test(stripComments(rolesSrc)));
check('Receptionist has NO clinical/consent/messaging/attachment caps',
  (() => {
    const m = rolesSrc.match(/ROLE_RECEPTIONIST\s*=>\s*\[[\s\S]*?\n\s*\],/);
    if (!m) return false;
    const block = stripComments(m[0]);
    return !/CAP_VIEW_CLINICAL|CAP_EDIT_CLINICAL|CAP_ACCESS_ATTACHMENTS|CAP_CLINIC_MESSAGING|CAP_MANAGE_CONSENTS|CAP_ARCHIVE_PATIENTS/.test(block);
  })());
check('Config enforces 5 MB max upload cap (5242880)', /5242880/.test(configSrc) && /min\(self::MAX_UPLOAD_BYTES/.test(configSrc));
check('StorageGuard defaults to unverified and supports outside-webroot + canary probe',
  /STATUS_UNVERIFIED/.test(storageSrc) && /STATUS_OUTSIDE_WEBROOT/.test(storageSrc) && /ensure_canary/.test(storageSrc) && /wp_remote_get/.test(storageSrc));
check('AttachmentService gates BOTH upload AND download on StorageGuard::is_verified_private()',
  (attSrc.match(/StorageGuard::is_verified_private\(\)/g) || []).length >= 2);
check('AttachmentService checks medical_document_uploads consent + magic bytes + SHA-256',
  attSrc.includes('medical_document_uploads') && attSrc.includes('has_valid_magic_bytes') && attSrc.includes("hash('sha256'"));
check('AppointmentService uses SELECT ... FOR UPDATE + duplicate-entry handling',
  apptSrc.includes('FOR UPDATE') && apptSrc.includes('is_duplicate_entry'));
check('AppointmentService cancel_by_patient restricts status IN (pending, confirmed)',
  /status IN \('pending', 'confirmed'\)/.test(apptSrc));
check('MessagingService checks electronic_communication consent + conversation_participants + rate limit',
  msgSrc.includes('electronic_communication') && msgSrc.includes('conversation_participants') && msgSrc.includes('RateLimiter::check'));

const fiveConsents = [
  'personal_data_processing',
  'medical_record_storage',
  'electronic_communication',
  'medical_document_uploads',
  'privacy_policy_acknowledgment',
];
check('ConsentService defines all 5 P0 granular consent categories', fiveConsents.every((c) => consentSrc.includes(`'${c}'`)));
check('Plugin.php uses CSRF nonce verification on admin-post actions',
  pluginSrc.includes('Nonce::') || pluginSrc.includes('check_admin_referer') || pluginSrc.includes('wp_verify_nonce'));
check('uninstall.php preserves clinical records by default', uninstallSrc.includes('CMS_CLINIC_ALLOW_DESTRUCTIVE_UNINSTALL'));
check('SCHEMA_RECONCILIATION.md exists and documents table reconciliation', fs.existsSync(reconPath) && fs.statSync(reconPath).size > 1000);

// 6. Check raw $wpdb->query calls without prepare() (informational/safety check)
console.log('\n[6] Raw SQL query audit');
for (const file of phpFiles) {
  const rel = path.relative(PLUGIN_ROOT, file);
  if (rel.startsWith('tests' + path.sep)) continue;
  const code = stripComments(fs.readFileSync(file, 'utf8'));
  const matches = [...code.matchAll(/\$wpdb->query\s*\(([\s\S]{0,180}?)\)/g)];
  for (const m of matches) {
    const arg = m[1].trim();
    const looksSafe = arg.includes('$wpdb->prepare(') ||
      /^'(START TRANSACTION|COMMIT|ROLLBACK)'$/i.test(arg) ||
      /^"SET FOREIGN_KEY_CHECKS\s*=\s*[01]"$/i.test(arg) ||
      /^\$sql\b/.test(arg) ||
      /^"DROP TABLE IF EXISTS `\{\$tbl\}`"$/i.test(arg);
    if (!looksSafe) {
      warn(`Review $wpdb->query in ${rel}: ${arg.replace(/\s+/g, ' ').slice(0, 90)}`);
    }
  }
}

console.log(`\nSummary: ${passed} passed, ${failed} failed, ${warnings.length} warnings.`);
if (warnings.length > 0) {
  console.log('Warnings (review manually):');
  for (const w of warnings) console.log(`  - ${w}`);
}
process.exit(failed > 0 ? 1 : 0);
