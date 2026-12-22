// Energy, onset, quiet boundaries and visual change. No speech inference.
export function rank({ energy, motion, settings: s }) {
    const n = energy.length,
        peak = Math.max(...energy, 0.001);
    const normalized = energy.map((v) => Math.sqrt(v / peak));
    const levels = energy.map((x) => Math.sqrt(x)).sort((a, b) => a - b);
    const loud = levels[Math.floor(n * 0.9)] || Math.sqrt(peak);
    const activity = energy.map((x) => Math.min(1, Math.sqrt(x) / loud));
    const hasSound = levels[n - 1] > 0;
    const candidates = [];
    const minimum = Math.min(s.minimum, Math.floor(n / s.shortest));
    for (let start = 0; start <= n - s.shortest; start++) {
        let sum = 0,
            quiet = 0,
            peaks = 0,
            cuts = 0;
        let best;
        for (
            let length = 1;
            length <= Math.min(s.longest, n - start);
            length++
        ) {
            const end = start + length;
            const i = end - 1;
            sum += activity[i] * 0.65 + motion[i] * 0.35;
            if (hasSound && activity[i] < 0.09) quiet++;
            if (
                activity[i] > 0.8 &&
                energy[i] > (energy[i - 1] || 0) &&
                energy[i] >= (energy[i + 1] || 0)
            )
                peaks++;
            if (motion[i] > 0.28) cuts++;
            if (length < s.shortest) continue;
            const hook = Math.max(
                0,
                normalized[start] - (normalized[start - 1] || 0),
            );
            const boundary =
                end === n
                    ? 1
                    : Math.max(motion[end], hasSound ? 1 - activity[end] : 0);
            const opening = Math.max(
                hook,
                activity[start] * 0.55,
                motion[start],
            );
            const pace = Math.min(1, ((peaks + cuts) * 4) / length);
            const score = Math.round(
                100 *
                    Math.max(
                        0,
                        (0.45 * sum) / length +
                            0.2 * opening +
                            0.2 * pace +
                            0.15 * boundary -
                            (0.45 * quiet) / length,
                    ),
            );
            // Keep a short alternative for tight timelines without storing
            // every possible duration for a multi-hour recording.
            if (length === s.shortest)
                candidates.push({ start, length, score });
            else if (!best || score > best.score)
                best = { start, length, score };
        }
        if (best) candidates.push(best);
    }
    candidates.sort((a, b) => b.score - a.score);
    const clips = [];
    let gaps = [[0, n]];
    for (const c of candidates) {
        const end = c.start + c.length;
        const gap = gaps.find(([a, b]) => a <= c.start && end <= b);
        if (!gap) continue;
        const remaining = gaps.filter((g) => g !== gap);
        remaining.push([gap[0], c.start], [end, gap[1]]);
        const capacity = remaining.reduce(
            (total, [a, b]) => total + Math.floor((b - a) / s.shortest),
            0,
        );
        if (clips.length + 1 + capacity < minimum) continue;
        gaps = remaining;
        clips.push(c);
        if (clips.length >= s.maximum) break;
    }
    return clips;
}
