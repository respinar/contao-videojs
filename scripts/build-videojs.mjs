#!/usr/bin/env node
/**
 * Builds the self-contained Video.js files this bundle ships in
 * public/videojs from node_modules/@videojs/cdn:
 *
 * - video-neutral.js / audio-neutral.js: each entry bundled into a single
 *   minified ES module with no further static imports.
 * - Runtime chunks the bundles lazy-load (language files via i18n.js, the
 *   WebVTT parser) stay as separate files next to the bundles: dynamic
 *   imports are kept external and every referenced chunk is copied from the
 *   CDN package. Language chunks are filtered by the "locales" list.
 * - global.css and the CDN LICENSE are copied verbatim.
 *
 * public/videojs is rebuilt from scratch on every run and verified to contain
 * everything the bundles reference.
 */

import { copyFile, mkdir, readFile, readdir, rm, stat } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import esbuild from "esbuild";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const source = path.join(root, "node_modules", "@videojs", "cdn");
const target = path.join(root, "public", "videojs");

// Entries to bundle; see contao/templates/content_element/videojs.html.twig.
// Add an entry here (e.g. "video.js" for the Default skin) and run "npm run build".
const entries = ["video-neutral.js", "audio-neutral.js"];

// Extra files copied verbatim next to the bundles.
const files = ["global.css", "LICENSE"];

// Player-UI language files to ship. i18n.js lazy-loads the chunk matching the
// page language ("en" is built into the entries and needs no file). Keep in
// sync with the languages of the target sites, or set to "*" to ship all
// languages the CDN package provides.
const locales = ["de", "fa"];

// Keeps dynamic imports as real imports resolving to files next to the
// bundle, instead of inlining every language into it. Static imports are
// bundled, so the entries stay self-contained.
const externalDynamicImports = {
    name: "external-dynamic-imports",
    setup(build) {
        build.onResolve({ filter: /^\.\// }, (args) => {
            if (args.kind === "dynamic-import") {
                return { path: args.path, external: true };
            }
        });
    },
};

// i18n.js lazy-loads language chunks through a <lang>: () => import(`./<chunk>`) map.
const localeEntryPattern = /"?([\w-]+)"?:\(\)=>import\(`\.\/([^`$]+)`\)/g;

// Import forms in the built bundles: static import"./x.js" / … from"./x.js"
// and dynamic import("./x.js") / import(`./x.js`).
const staticImportPattern = /(?:^|[^\w$.])(?:import|from)\s*(["'])([^"']+)\1/g;
const dynamicImportPattern = /(?:^|[^\w$.])import\s*\(\s*(["'`])([^"'`$]+)\1/g;

async function exists(file) {
    return stat(file).then(() => true, () => false);
}

async function main() {
    if (!(await exists(source))) {
        console.error(`Unable to find ${path.relative(root, source)}. Run "npm install" first.`);
        process.exit(1);
    }

    const { version } = JSON.parse(await readFile(path.join(source, "package.json"), "utf8"));

    // Resolve the language keys i18n.js provides to their chunk files.
    const i18nFile = path.join(source, "i18n.js");
    const localeChunks = new Map();

    if (await exists(i18nFile)) {
        const code = await readFile(i18nFile, "utf8");

        for (const [, key, specifier] of code.matchAll(localeEntryPattern)) {
            localeChunks.set(path.basename(specifier), key);
        }
    }

    await rm(target, { recursive: true, force: true });
    await mkdir(target, { recursive: true });

    await esbuild.build({
        entryPoints: entries.map((entry) => path.join(source, entry)),
        outdir: target,
        bundle: true,
        format: "esm",
        charset: "utf8",
        minify: true,
        legalComments: "inline",
        plugins: [externalDynamicImports],
        logLevel: "silent",
    });

    for (const file of files) {
        if (!(await exists(path.join(source, file)))) {
            console.error(`Missing file in ${path.relative(root, source)}: ${file}`);
            process.exitCode = 1;
            continue;
        }

        await copyFile(path.join(source, file), path.join(target, file));
    }

    const problems = [];

    // Copy every runtime chunk the bundles lazy-load. Language chunks only if
    // their locale is configured; everything else (e.g. the WebVTT parser) is
    // required and always shipped.
    for (const entry of entries) {
        const code = await readFile(path.join(target, entry), "utf8");

        staticImportPattern.lastIndex = 0;
        for (const match of code.matchAll(staticImportPattern)) {
            problems.push(`${match[2]} (static import in ${entry}, but the bundle should be self-contained)`);
        }

        dynamicImportPattern.lastIndex = 0;
        for (const match of code.matchAll(dynamicImportPattern)) {
            const specifier = match[2];
            const basename = path.basename(specifier);

            if (localeChunks.has(basename)) {
                continue;
            }

            const from = path.join(source, basename);

            if (!specifier.startsWith("./") || !(await exists(from))) {
                problems.push(`${specifier} (lazy-loaded by ${entry}, but not found in the CDN package)`);
                continue;
            }

            await copyFile(from, path.join(target, basename));
        }
    }

    const shippedLocales = [];

    for (const [basename, key] of localeChunks) {
        const from = path.join(source, basename);

        if (!locales.includes("*") && !locales.includes(key)) {
            continue;
        }

        if (!(await exists(from))) {
            problems.push(`${basename} (language chunk for "${key}", but not found in the CDN package)`);
            continue;
        }

        await copyFile(from, path.join(target, basename));
        shippedLocales.push(key);
    }

    // The bundles must not reference anything outside public/videojs, apart
    // from languages we deliberately do not ship.
    const shipped = new Set(await readdir(target));
    const skippedLocales = new Set(
        [...localeChunks.keys()].filter((basename) => !shipped.has(basename)),
    );

    for (const entry of entries) {
        const code = await readFile(path.join(target, entry), "utf8");

        dynamicImportPattern.lastIndex = 0;
        for (const match of code.matchAll(dynamicImportPattern)) {
            const basename = path.basename(match[2]);

            if (!shipped.has(basename) && !skippedLocales.has(basename)) {
                problems.push(`${match[2]} (lazy-loaded by ${entry}, but not shipped)`);
            }
        }
    }

    let bytes = 0;

    for (const file of [...shipped].sort()) {
        bytes += (await stat(path.join(target, file))).size;
    }

    console.log(`Built ${shipped.size} file(s) (${(bytes / 1024).toFixed(0)} KiB) in ${path.relative(root, target)} from @videojs/cdn ${version}.`);

    if (shippedLocales.length > 0) {
        console.log(`Shipped player languages: ${shippedLocales.sort().join(", ")}.`);
    }

    if (problems.length > 0) {
        console.error("Problems:");
        for (const problem of problems) {
            console.error(` - ${problem}`);
        }
        process.exitCode = 1;
    }
}

await main();
