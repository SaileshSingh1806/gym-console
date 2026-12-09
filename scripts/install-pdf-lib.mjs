import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, copyFileSync, cpSync, rmSync, existsSync } from 'node:fs';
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
    const version = '5.4.624';
    execFileSync(npm, ['pack','pdfjs-dist@'+version,'--ignore-scripts','--pack-destination',temp], {stdio:'inherit', shell:process.platform === 'win32'});
    execFileSync('tar', ['-xf',join(temp,'pdfjs-dist-'+version+'.tgz'),'-C',temp], {stdio:'inherit'});
    const viewer = resolve('public/build/pdfjs-'+version);
    mkdirSync(viewer,{recursive:true});
    for (const file of ['pdf.mjs','pdf.worker.mjs']) copyFileSync(join(temp,'package/legacy/build',file),join(viewer,file));
    // Serve module scripts with .js extension for shared hosts without .mjs MIME mapping.
    copyFileSync(join(viewer,'pdf.mjs'),join(viewer,'viewer.js'));
    copyFileSync(join(viewer,'pdf.worker.mjs'),join(viewer,'viewer-worker.js'));
    for (const dir of ['cmaps','standard_fonts','wasm']) cpSync(join(temp,'package',dir),join(viewer,dir),{recursive:true});
    copyFileSync(join(temp,'package/LICENSE'),join(viewer,'LICENSE'));
} finally { rmSync(temp,{recursive:true,force:true}); }
