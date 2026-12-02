import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, copyFileSync, rmSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
const target = resolve('public/build/pdf-lib-1.17.1.min.js');
const temp = mkdtempSync(join(tmpdir(), 'gdh-pdf-'));
try {
    const npm = process.platform === 'win32' ? 'npm.cmd' : 'npm';
    execFileSync(npm, ['pack','pdf-lib@1.17.1','--ignore-scripts','--pack-destination',temp], {stdio:'inherit', shell:process.platform === 'win32'});
    execFileSync('tar', ['-xf',join(temp,'pdf-lib-1.17.1.tgz'),'-C',temp,'package/dist/pdf-lib.min.js'], {stdio:'inherit'});
    mkdirSync(resolve('public/build'),{recursive:true});
    copyFileSync(join(temp,'package/dist/pdf-lib.min.js'),target);
    if(!existsSync(target)) throw new Error('PDF library installation failed');
} finally { rmSync(temp,{recursive:true,force:true}); }
