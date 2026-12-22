import { existsSync, readFileSync, writeFileSync } from "node:fs";
import { parseEnv } from "node:util";
import { randomBytes } from "node:crypto";
import { spawn } from "node:child_process";

const file = ".env.worker";
if (!existsSync(file)) {
    writeFileSync(
        file,
        "REEL_SITE_URL=\nREEL_WORKER_TOKEN=" +
            randomBytes(32).toString("hex") +
            "\nREEL_CONCURRENCY=2\n",
        { flag: "wx", mode: 0o600 },
    );
}
const config = parseEnv(readFileSync(file, "utf8"));
if (!config.REEL_SITE_URL) {
    console.log(
        "Set REEL_SITE_URL in .env.worker and copy its REEL_WORKER_TOKEN line to the hosted .env. Then run npm run hosted-worker.",
    );
    process.exit(1);
}
const local = existsSync(".env") ? parseEnv(readFileSync(".env", "utf8")) : {};
const python = config.YOUTUBE_PYTHON || local.YOUTUBE_PYTHON || "python";
const ffmpeg = config.YOUTUBE_FFMPEG || local.YOUTUBE_FFMPEG || "ffmpeg";
const child = spawn(python, ["-B", "scripts/hosted_worker.py"], {
    stdio: "inherit",
    env: { ...process.env, ...config, YOUTUBE_FFMPEG: ffmpeg },
});
child.on("error", () =>
    console.error("Could not start Python. Check YOUTUBE_PYTHON."),
);
child.on("exit", (code) => (process.exitCode = code ?? 1));
