import { readFileSync } from "node:fs";
import { rank } from "../resources/js/media/rank.js";
process.stdout.write(JSON.stringify(rank(JSON.parse(readFileSync(0, "utf8")))));
