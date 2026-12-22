import { rank } from "./rank.js";
self.onmessage = ({ data }) => self.postMessage(rank(data));
