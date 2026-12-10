// Valida con el parser y el renderizador reales de Mermaid todos los bloques ```mermaid de una bóveda.
//
//   cd tools/mermaid && npm install && npx playwright install chromium
//   node validate.js /ruta/a/tu/boveda
//
// Termina con código 1 si algún diagrama no es válido o si no se encontró ninguno.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

function markdownFiles(directory) {
    return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const full = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            return entry.name.startsWith('.') ? [] : markdownFiles(full);
        }

        return entry.name.endsWith('.md') ? [full] : [];
    });
}

(async () => {
    const root = process.argv[2];
    if (!root) {
        console.error('Uso: node validate.js /ruta/a/la/boveda');
        process.exit(2);
    }

    const blocks = [];
    for (const file of markdownFiles(root)) {
        const text = fs.readFileSync(file, 'utf8');
        const regex = /```mermaid\n([\s\S]*?)\n```/g;
        let match;
        while ((match = regex.exec(text)) !== null) {
            blocks.push({ file: path.relative(root, file), code: match[1] });
        }
    }

    const browser = await chromium.launch();
    const page = await browser.newPage();
    await page.setContent('<html><body></body></html>');
    await page.addScriptTag({ path: require.resolve('mermaid/dist/mermaid.min.js') });
    await page.evaluate(() => window.mermaid.initialize({ startOnLoad: false, securityLevel: 'strict' }));

    let failures = 0;
    for (const [index, block] of blocks.entries()) {
        const result = await page.evaluate(async ({ code, index }) => {
            try {
                await window.mermaid.parse(code);
                const { svg } = await window.mermaid.render('diagrama' + index, code);
                return { ok: true, nodes: (svg.match(/class="node/g) || []).length };
            } catch (error) {
                return { ok: false, error: String(error && error.message ? error.message : error) };
            }
        }, { code: block.code, index });

        if (!result.ok) {
            failures++;
        }

        console.log(`${result.ok ? 'OK  ' : 'FALLO'} ${block.file} ${result.ok ? `(${result.nodes} nodos)` : result.error}`);
    }

    await browser.close();
    console.log(`${blocks.length} diagramas, ${failures} fallos`);
    process.exit(failures === 0 && blocks.length > 0 ? 0 : 1);
})();
