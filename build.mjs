import { build, context } from "esbuild-wasm";
const options = {
    entryPoints: [
        "resources/js/app.js",
        "resources/css/app.css",
        "resources/js/media/rank.worker.js",
    ],
    bundle: true,
    format: "esm",
    splitting: true,
    minify: true,
    outdir: "public/build",
    entryNames: "[name]",
    loader: { ".woff2": "file", ".ttf": "file" },
    external: ["/creator.webp", "/ride.webp"],
};
if (process.argv.includes("--watch")) await (await context(options)).watch();
else await build(options);
