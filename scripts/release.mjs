/**
 * Cuts a release: `node scripts/release.mjs <version> [--dry-run]`.
 *
 * Holds on until CI has passed on what `main` is now, writes the version in
 * appinfo/info.xml, dates what is under "Unreleased" in the changelog, commits,
 * tags and pushes. .github/workflows/release.yml tests the tag on every
 * Nextcloud supported and puts mihrab.tar.gz on GitHub's release.
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const REPO = 'MihrabHQ/mihrab-nextcloud';
const [version, flag] = process.argv.slice(2);
const dry = flag === '--dry-run';
const run = (cmd, ...args) => execFileSync(cmd, args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] }).trim();
const stop = why => {
  console.error(`release: ${why}`);
  process.exit(1);
};

if (!/^\d+\.\d+\.\d+$/.test(version ?? '') || (flag && !dry)) stop('usage: node scripts/release.mjs <x.y.z> [--dry-run]');
if (run('git', 'status', '--porcelain')) stop('there are changes that are not committed');
if (run('git', 'branch', '--show-current') !== 'main') stop('not on main');
run('git', 'fetch', '--quiet', '--tags', 'origin');
const head = run('git', 'rev-parse', 'HEAD');
if (head !== run('git', 'rev-parse', 'origin/main')) stop('main is not what origin has');
if (run('git', 'tag', '--list', `v${version}`)) stop(`v${version} is there already`);

let info = fs.readFileSync('appinfo/info.xml', 'utf8');
const before = /<version>([\d.]+)<\/version>/.exec(info)[1];
const order = v => v.split('.').reduce((n, part) => n * 1e4 + Number(part), 0);
if (order(version) < order(before)) stop(`${version} is before ${before}`);
info = info.replace(`<version>${before}</version>`, `<version>${version}</version>`);

let log = fs.readFileSync('CHANGELOG.md', 'utf8');
if (!/^## Unreleased\n([\s\S]*?)(?=^## |$(?![\s\S]))/m.exec(log)?.[1].trim()) stop('there is nothing under "Unreleased" in CHANGELOG.md');
log = log.replace('## Unreleased\n', `## Unreleased\n\n## ${version} (${new Date().toISOString().slice(0, 10)})\n`);

const ci = run('gh', 'run', 'list', '-R', REPO, '--workflow', 'ci.yml', '--commit', head, '--limit', '1', '--json', 'conclusion', '--jq', '.[0].conclusion');
if (ci !== 'success') stop(`CI has not passed on ${head.slice(0, 7)} (${ci || 'not finished'})`);

if (dry) {
  console.log(`${version} could be released. Nothing was written, committed or pushed.`);
} else {
  fs.writeFileSync('appinfo/info.xml', info);
  fs.writeFileSync('CHANGELOG.md', log);
  run('git', 'commit', '--quiet', '--all', '-m', `Release ${version}`);
  run('git', 'tag', '-a', `v${version}`, '-m', version);
  run('git', 'push', '--quiet', '--atomic', 'origin', 'main', `v${version}`);
  console.log(`v${version} is on its way: gh run watch -R ${REPO}`);
}
