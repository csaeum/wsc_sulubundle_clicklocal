/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

// Compiles mail-src/bodies/*.mjml into src/Resources/views/mail/<name>.html.twig.
// The result is committed, because the server of an installation has no Node.js.
// Two placeholders of the sources become Twig output: the brand colour and the logo address.
import { mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import mjml2html from 'mjml';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const bodies = join(root, 'mail-src', 'bodies');
const target = join(root, 'src', 'Resources', 'views', 'mail');

// Semgrep flags every href with a variable. These links are admin URLs from the router or the brand links, which
// MailBrand limits to http(s) addresses, so each such line gets a targeted exception with the reason.
const hrefException = '{# nosemgrep: generic.html-templates.security.var-in-href.var-in-href - URL from the router or MailBrand (http/https only), not user input #}';

const replacements = [
  ['#1a56db', '{{ brand.color }}'],
  ['https://brand.invalid/logo.png', '{{ brand.logo }}'],
];

mkdirSync(target, { recursive: true });
let failed = false;

for (const file of readdirSync(bodies).filter((name) => name.endsWith('.mjml')).sort()) {
  const path = join(bodies, file);
  const { html, errors } = await mjml2html(readFileSync(path, 'utf8'), {
    filePath: path,
    // MJML 5 ignores includes by default, and follows them only inside the folder of the file unless the root is allowed
    ignoreIncludes: false,
    includePath: [join(root, 'mail-src')],
    validationLevel: 'strict',
    keepComments: false,
    minify: false,
  });

  if (errors.length > 0) {
    failed = true;
    for (const error of errors) {
      console.error(`${file}: ${error.formattedMessage ?? error.message}`);
    }
    continue;
  }

  // A denied or unreadable include leaves only a comment behind and no error, so it is checked here
  if (/mj-include (denied|fails)/.test(html) || !html.includes('{{ brand.name }}')) {
    failed = true;
    console.error(`${file}: header, footer or head could not be included`);
    continue;
  }

  let output = html;
  for (const [from, to] of replacements) {
    output = output.split(from).join(to);
  }

  output = output
    .split('\n')
    .map((line) => (line.includes('href="{{ ') ? `${line.match(/^\s*/)[0]}${hrefException}\n${line}` : line))
    .join('\n');

  const name = file.replace(/\.mjml$/, '');
  // The brand is set first: its colour is used in the head, before the body starts (strict_variables is on in dev)
  const header = `{# Generated from mail-src/bodies/${file} by "npm run build:mails". Do not edit here, change the source. #}\n{%- set brand = wsc_clicklocal_mail_brand() -%}\n`;
  writeFileSync(join(target, `${name}.html.twig`), header + output.trimEnd() + '\n');
  console.log(`built ${name}.html.twig`);
}

if (failed) {
  process.exit(1);
}
