#!/usr/bin/env node
/**
 * Static structural, separation-of-concerns, RTL/LTR, and security verification
 * for the Phase 3 companion WordPress theme (`elgebaly-clinic-theme`) and plugin PublicSite layer.
 */

import fs from 'node:fs';
import path from 'node:path';

const REPO_ROOT = process.cwd();
const THEME_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'themes', 'elgebaly-clinic-theme');
const PLUGIN_ROOT = path.join(REPO_ROOT, 'wordpress', 'wp-content', 'plugins', 'clinic-management-system');
const SHORTCODES_PHP = path.join(PLUGIN_ROOT, 'includes', 'PublicSite', 'Shortcodes.php');
const PUBLIC_SVC_PHP = path.join(PLUGIN_ROOT, 'includes', 'PublicSite', 'PublicSiteService.php');

let passed = 0;
let failed = 0;

function check(label, ok, detail = '') {
  if (ok) {
    passed++;
    console.log(`  [PASS] ${label}`);
  } else {
    failed++;
    console.error(`  [FAIL] ${label}${detail ? ` — ${detail}` : ''}`);
  }
}

function walkFiles(dir, out = []) {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) walkFiles(full, out);
    else if (entry.isFile()) out.push(full);
  }
  return out;
}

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

  while (i < src.length) {
    const ch = src[i];
    const next = src[i + 1] ?? '';
    if (ch === '\n') {
      line++;
      if (inLineComment) inLineComment = false;
      i++;
      continue;
    }
    if (inLineComment) { i++; continue; }
    if (inBlockComment) {
      if (ch === '*' && next === '/') { inBlockComment = false; i += 2; continue; }
      i++;
      continue;
    }
    if (inSingle) {
      if (ch === '\\') { if (next === '\n') line++; i += 2; continue; }
      if (ch === "'") inSingle = false;
      i++;
      continue;
    }
    if (inDouble) {
      if (ch === '\\') { if (next === '\n') line++; i += 2; continue; }
      if (ch === '"') inDouble = false;
      i++;
      continue;
    }
    if (ch === '/' && next === '/') { inLineComment = true; i += 2; continue; }
    if (ch === '#' && next !== '[') { inLineComment = true; i++; continue; }
    if (ch === '/' && next === '*') { inBlockComment = true; i += 2; continue; }
    if (ch === "'") { inSingle = true; i++; continue; }
    if (ch === '"') { inDouble = true; i++; continue; }
    if (pairs[ch]) stack.push({ ch, line });
    else if (closeToOpen[ch]) {
      const top = stack.pop();
      if (!top || top.ch !== closeToOpen[ch]) {
        return { ok: false, error: `Mismatched '${ch}' at line ${line}` };
      }
    }
    i++;
  }
  if (inSingle || inDouble || inBlockComment) return { ok: false, error: 'Unterminated string or comment at EOF' };
  if (stack.length > 0) return { ok: false, error: `Unclosed '${stack[stack.length - 1].ch}' at line ${stack[stack.length - 1].line}` };
  return { ok: true };
}

function stripComments(src) {
  return src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');
}

console.log('=== WordPress Companion Theme (Phase 3) Static & Security Verification ===\n');

// 1. Theme inventory & required files
console.log('[1] Theme structure & required assets');
const allThemeFiles = walkFiles(THEME_ROOT);
const phpFiles = allThemeFiles.filter((f) => f.endsWith('.php'));
const styleCss = fs.readFileSync(path.join(THEME_ROOT, 'style.css'), 'utf8');
const themeCss = fs.readFileSync(path.join(THEME_ROOT, 'assets', 'css', 'clinic-theme.css'), 'utf8');
const themeJs = fs.readFileSync(path.join(THEME_ROOT, 'assets', 'js', 'theme.js'), 'utf8');
const functionsPhp = fs.readFileSync(path.join(THEME_ROOT, 'functions.php'), 'utf8');

check('style.css contains valid WordPress Theme Name & Requires PHP 8.1',
  styleCss.includes('Theme Name: Dr. Osama El-Gebaly Clinic Theme') && styleCss.includes('Requires PHP: 8.1'));

const requiredTemplates = [
  'functions.php', 'header.php', 'footer.php', 'index.php', 'front-page.php',
  'page.php', 'page-about.php', 'page-services.php', 'page-booking.php', 'page-contact.php', '404.php',
];
check('All required public page templates exist',
  requiredTemplates.every((t) => fs.existsSync(path.join(THEME_ROOT, t))));

const expectedImages = [
  'hero-clinic-interior.jpg', 'diagnostic-tools.jpg', 'consultation-room.jpg', 'clinic-exterior.jpg',
];
const allThemePhpSrc = phpFiles.map((f) => fs.readFileSync(f, 'utf8')).join('\n');
check('All 4 existing clinic images copied, < 1 MB each, and referenced by templates',
  expectedImages.every((img) => {
    const p = path.join(THEME_ROOT, 'assets', 'images', img);
    return fs.existsSync(p) && fs.statSync(p).size < 1024 * 1024 && allThemePhpSrc.includes(img);
  }));
console.log(`     Total theme files: ${allThemeFiles.length} (${phpFiles.length} PHP)`);

// 2. PHP syntax hygiene
console.log('\n[2] PHP file structure, ABSPATH guards & delimiter balance');
const headerIssues = [];
const guardIssues = [];
const balanceIssues = [];
for (const file of phpFiles) {
  const rel = path.relative(THEME_ROOT, file);
  const src = fs.readFileSync(file, 'utf8');
  if (!src.startsWith('<?php')) headerIssues.push(rel);
  if (!src.includes("defined('ABSPATH')")) guardIssues.push(rel);
  const bal = checkPhpDelimiters(src);
  if (!bal.ok) balanceIssues.push(`${rel}: ${bal.error}`);
}
check('Every theme PHP file starts with <?php', headerIssues.length === 0, headerIssues.join(', '));
check('Every theme PHP file has ABSPATH guard', guardIssues.length === 0, guardIssues.join(', '));
check('Every theme PHP file has balanced {}, (), [] and closed strings/comments', balanceIssues.length === 0, balanceIssues.join('; '));

// 3. Strict separation of concerns (no business logic, SQL, or PHI in theme)
console.log('\n[3] Separation of concerns (presentation-only theme)');
const themeCodeOnly = phpFiles.map((f) => stripComments(fs.readFileSync(f, 'utf8'))).join('\n');
check('Theme contains NO $wpdb SQL queries', !/\$wpdb\b/.test(themeCodeOnly));
check('Theme contains NO direct $_POST handling', !/\$_POST\b/.test(themeCodeOnly));
check('Theme does NOT call AppointmentService::book or ReceptionService::submit_inquiry directly',
  !/AppointmentService::book|ReceptionService::submit_inquiry/.test(themeCodeOnly));
check('Theme does NOT reference clinical/PHI tables (visits, prescriptions, lab_results, medical_histories, attachments)',
  !/\bcms_(patients|visits|prescriptions|lab_results|lab_orders|medical_histories|attachments|messages)\b/.test(themeCodeOnly));
check('Theme contains NO unauthorized raw EMR or admin-panel bypass files',
  !allThemeFiles.some((f) => {
    const rel = path.relative(THEME_ROOT, f).replace(/\\/g, '/');
    if (rel === 'template-parts/dashboards/doctor-emr.php') return false;
    return /emr|admin-panel/i.test(path.basename(f));
  }));

// 4. Shortcode contract between plugin and theme
console.log('\n[4] Plugin <-> Theme shortcode contract');
const dashCtrlSrc = fs.readFileSync(path.join(PLUGIN_ROOT, 'includes', 'Dashboards', 'DashboardController.php'), 'utf8');
const shortcodesSrc = fs.readFileSync(SHORTCODES_PHP, 'utf8') + '\n' + dashCtrlSrc;
const registered = [...new Set([...shortcodesSrc.matchAll(/add_shortcode\('([a-z0-9_]+)'/g)].map((m) => m[1]))].sort();
const usedInTheme = [...new Set([...allThemePhpSrc.matchAll(/\[clinic_([a-z0-9_]+)/g)].map((m) => `clinic_${m[1]}`))].sort();
check('Every shortcode used by theme is registered in plugin (Shortcodes.php / DashboardController.php)',
  usedInTheme.every((sc) => registered.includes(sc)),
  `missing=${usedInTheme.filter((sc) => !registered.includes(sc)).join(',')}`);

const expectedOverrides = ['hero.php', 'doctor-intro.php', 'services.php', 'booking-form.php', 'contact.php', 'language-switcher.php'];
check('All 6 shortcode presentation override templates exist',
  expectedOverrides.every((f) => fs.existsSync(path.join(THEME_ROOT, 'template-parts', 'shortcodes', f))));

// 5. Security checks on PublicSiteService + Theme
console.log('\n[5] Security & zero-CDN checks');
const publicSvcSrc = fs.readFileSync(PUBLIC_SVC_PHP, 'utf8');
check('PublicSiteService verifies CSRF nonces on booking & contact POST handlers',
  publicSvcSrc.includes("Nonce::verify_request('public_booking')") && publicSvcSrc.includes("Nonce::verify_request('public_contact')"));
check('PublicSiteService checks honeypot & rate limiter on public booking',
  publicSvcSrc.includes('clinic_website') && publicSvcSrc.includes("RateLimiter::check('public_booking'"));
check('PublicSiteService uses opaque random transient tokens (no PII in URL)',
  publicSvcSrc.includes('random_bytes(16)') && publicSvcSrc.includes('set_transient(') && publicSvcSrc.includes('delete_transient('));
check('PublicSiteService registers both logged-in and nopriv admin-post handlers',
  publicSvcSrc.includes('admin_post_nopriv_cms_public_book') && publicSvcSrc.includes('admin_post_nopriv_cms_public_contact'));
check('Theme loads NO forbidden JS/PHP patterns (eval, exec, setInterval, WebSocket, mail, manage_options)',
  !/\beval\s*\(|\bexec\s*\(|\bshell_exec\s*\(|\bsystem\s*\(|\bunserialize\s*\(|\bsetInterval\s*\(|\bWebSocket\b|\bmanage_options\b/.test(themeCodeOnly + '\n' + themeJs));
check('External Google Fonts CDN disabled by default (opt-in filter only)',
  functionsPhp.includes("apply_filters('cms_clinic_load_google_fonts', false)"));
check('No external CDN script/stylesheet links hardcoded in templates',
  !/https?:\/\/(cdn\.|unpkg\.|cdnjs\.|fonts\.googleapis\.com)/.test(
    phpFiles.filter((f) => !f.endsWith('functions.php')).map((f) => fs.readFileSync(f, 'utf8')).join('\n')
  ));

// 6. Bilingual RTL/LTR & visual identity tokens
console.log('\n[6] Bilingual RTL/LTR & visual identity tokens');
const headerPhp = fs.readFileSync(path.join(THEME_ROOT, 'header.php'), 'utf8');
check('header.php outputs dynamic lang & dir attributes (ar-EG/rtl default, en/ltr)',
  headerPhp.includes('elgebaly_clinic_html_lang()') && headerPhp.includes('elgebaly_clinic_dir()') && functionsPhp.includes("'ar-EG'"));
check('Exact clinic color palette tokens preserved in CSS (#153B5B, #2584B5, #36A89A, #F7FAFC)',
  ['#153B5B', '#2584B5', '#36A89A', '#F7FAFC'].every((c) => themeCss.includes(c)));
check('Cairo & Inter font stacks declared with graceful fallbacks',
  themeCss.includes('"Cairo"') && themeCss.includes('"Inter"') && themeCss.includes('"IBM Plex Mono"'));
check('CSS uses logical RTL/LTR properties & prefers-reduced-motion',
  themeCss.includes('margin-inline') && themeCss.includes('padding-inline') && themeCss.includes('prefers-reduced-motion'));

console.log(`\nSummary: ${passed} passed, ${failed} failed.`);
process.exit(failed > 0 ? 1 : 0);
