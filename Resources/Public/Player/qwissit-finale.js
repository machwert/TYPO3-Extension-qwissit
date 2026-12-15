/*! Qwissit widget finale – built by scripts/build-widget-finale.mjs, do not edit.
 * sources: packages/shared-mobile/src/utils/finaleSurprise.ts, packages/shared-mobile/src/utils/motifSketch.ts
 * source-hash: acf49d8ae61867e837b57f0af9acc28c74f6d7129cf28d829ae9a46fffd1e832
 */
(function () {
  'use strict';
  var api = {};
  // packages/shared-mobile/src/utils/finaleSurprise.ts
  Object.assign(api, (function () {
    const SURPRISE_SOUNDS = [
        'zoom', 'whoosh', 'arrive', 'drop', 'thud', 'lift', 'ufo', 'beam', 'pop', 'gulp', 'wings', 'zap',
        'clank', 'ignite', 'launch', 'bubble', 'wind', 'reel', 'flutter', 'boing', 'poof', 'boom', 'rattle', 'shine',
    ];
    const STEP = 40;
    const IDLE = { x: 0, y: 0, r: 0, sx: 1, sy: 1, o: 1 };
    function splitHero(xml) {
        var _a;
        const open = xml.match(/<g\b[^>]*\bid="hero"[^>]*>/);
        if (!open || open.index === undefined)
            return null;
        const start = open.index;
        let depth = 0, end = -1;
        const re = /<(\/?)g\b[^>]*?(\/?)>/g;
        re.lastIndex = start;
        for (let m = re.exec(xml); m; m = re.exec(xml)) {
            if (m[2])
                continue;
            depth += m[1] ? -1 : 1;
            if (depth === 0) {
                end = m.index + m[0].length;
                break;
            }
        }
        if (end < 0)
            return null;
        const svgOpen = xml.match(/<svg\b[^>]*>/);
        if (!svgOpen || svgOpen.index === undefined)
            return null;
        const bodyStart = svgOpen.index + svgOpen[0].length;
        const defs = ((_a = xml.match(/<defs[\s\S]*?<\/defs>/g)) !== null && _a !== void 0 ? _a : []).join('');
        const strip = (s) => s.replace(/<defs[\s\S]*?<\/defs>/g, '');
        const hero = xml.slice(start, end);
        const box = boundingBox(hero);
        if (!box)
            return null;
        return {
            head: svgOpen[0] + defs,
            back: strip(xml.slice(bodyStart, start)),
            front: strip(xml.slice(end, xml.lastIndexOf('</svg>'))),
            hero,
            dir: /data-dir="left"/.test(open[0]) ? 'left' : 'right',
            box,
        };
    }
    const mul = (a, b) => [a[0] * b[0] + a[2] * b[1], a[1] * b[0] + a[3] * b[1], a[0] * b[2] + a[2] * b[3], a[1] * b[2] + a[3] * b[3], a[0] * b[4] + a[2] * b[5] + a[4], a[1] * b[4] + a[3] * b[5] + a[5]];
    const ID = [1, 0, 0, 1, 0, 0];
    function parseTransform(t) {
        var _a;
        let m = ID;
        if (!t)
            return m;
        for (const [, fn, args] of t.matchAll(/(\w+)\s*\(([^)]*)\)/g)) {
            const a = args.split(/[\s,]+/).filter(Boolean).map(Number);
            if (fn === 'translate')
                m = mul(m, [1, 0, 0, 1, a[0] || 0, a[1] || 0]);
            else if (fn === 'scale')
                m = mul(m, [a[0], 0, 0, (_a = a[1]) !== null && _a !== void 0 ? _a : a[0], 0, 0]);
            else if (fn === 'rotate') {
                const r = (a[0] * Math.PI) / 180, c = Math.cos(r), s = Math.sin(r), x = a[1] || 0, y = a[2] || 0;
                m = mul(mul(mul(m, [1, 0, 0, 1, x, y]), [c, s, -s, c, 0, 0]), [1, 0, 0, 1, -x, -y]);
            }
            else if (fn === 'matrix' && a.length === 6)
                m = mul(m, a);
            else if (fn === 'skewX')
                m = mul(m, [1, 0, Math.tan((a[0] * Math.PI) / 180), 1, 0, 0]);
            else if (fn === 'skewY')
                m = mul(m, [1, Math.tan((a[0] * Math.PI) / 180), 0, 1, 0, 0]);
        }
        return m;
    }
    const num = (attrs, name) => { var _a, _b; return parseFloat((_b = (_a = attrs.match(new RegExp(`\\s${name}="([^"]*)"`))) === null || _a === void 0 ? void 0 : _a[1]) !== null && _b !== void 0 ? _b : '0') || 0; };
    function arcPoints(x1, y1, rx, ry, rotDeg, large, sweep, x2, y2) {
        if (!rx || !ry || (x1 === x2 && y1 === y2))
            return [];
        const phi = (rotDeg * Math.PI) / 180, cos = Math.cos(phi), sin = Math.sin(phi);
        const dx = (x1 - x2) / 2, dy = (y1 - y2) / 2;
        const x1p = cos * dx + sin * dy, y1p = -sin * dx + cos * dy;
        const lambda = (x1p * x1p) / (rx * rx) + (y1p * y1p) / (ry * ry);
        if (lambda > 1) {
            const s = Math.sqrt(lambda);
            rx *= s;
            ry *= s;
        }
        const num = rx * rx * ry * ry - rx * rx * y1p * y1p - ry * ry * x1p * x1p;
        const den = rx * rx * y1p * y1p + ry * ry * x1p * x1p;
        const coef = (large === sweep ? -1 : 1) * Math.sqrt(Math.max(0, num / den));
        const cxp = (coef * rx * y1p) / ry, cyp = (-coef * ry * x1p) / rx;
        const cx = cos * cxp - sin * cyp + (x1 + x2) / 2, cy = sin * cxp + cos * cyp + (y1 + y2) / 2;
        const ang = (ux, uy, vx, vy) => Math.atan2(ux * vy - uy * vx, ux * vx + uy * vy);
        const t1 = ang(1, 0, (x1p - cxp) / rx, (y1p - cyp) / ry);
        let dt = ang((x1p - cxp) / rx, (y1p - cyp) / ry, (-x1p - cxp) / rx, (-y1p - cyp) / ry);
        if (!sweep && dt > 0)
            dt -= 2 * Math.PI;
        else if (sweep && dt < 0)
            dt += 2 * Math.PI;
        const out = [];
        for (let k = 1; k < 24; k++) {
            const t = t1 + (dt * k) / 24, ex = rx * Math.cos(t), ey = ry * Math.sin(t);
            out.push([cos * ex - sin * ey + cx, sin * ex + cos * ey + cy]);
        }
        return out;
    }
    function pathPoints(d) {
        var _a;
        const out = [];
        const tokens = (_a = d.match(/[a-zA-Z]|-?(?:\d+\.?\d*|\.\d+)(?:e-?\d+)?/g)) !== null && _a !== void 0 ? _a : [];
        let i = 0, cmd = '', x = 0, y = 0, sx = 0, sy = 0;
        const n = () => { var _a; return parseFloat((_a = tokens[i++]) !== null && _a !== void 0 ? _a : '0'); };
        while (i < tokens.length) {
            if (/[a-zA-Z]/.test(tokens[i]))
                cmd = tokens[i++];
            const rel = cmd !== cmd.toUpperCase(), C = cmd.toUpperCase();
            const pt = () => { const a = n(), b = n(); return rel ? [x + a, y + b] : [a, b]; };
            if (C === 'Z') {
                x = sx;
                y = sy;
                continue;
            }
            if (C === 'H') {
                const a = n();
                x = rel ? x + a : a;
                out.push([x, y]);
                continue;
            }
            if (C === 'V') {
                const a = n();
                y = rel ? y + a : a;
                out.push([x, y]);
                continue;
            }
            if (C === 'A') {
                const rx = Math.abs(n()), ry = Math.abs(n()), rot = n(), large = n(), sweep = n();
                const [nx, ny] = pt();
                out.push([nx, ny], ...arcPoints(x, y, rx, ry, rot, large !== 0, sweep !== 0, nx, ny));
                x = nx;
                y = ny;
                continue;
            }
            const count = C === 'C' ? 3 : C === 'S' || C === 'Q' ? 2 : C === 'M' || C === 'L' || C === 'T' ? 1 : 0;
            if (!count) {
                i++;
                continue;
            }
            const pts = [];
            for (let k = 0; k < count; k++)
                pts.push(pt());
            out.push(...pts);
            [x, y] = pts[pts.length - 1];
            if (C === 'M') {
                sx = x;
                sy = y;
                cmd = rel ? 'l' : 'L';
            }
        }
        return out;
    }
    function boundingBox(fragment) {
        var _a, _b, _c, _d, _e;
        const stack = [ID];
        let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
        const add = (m, px, py) => {
            const X = m[0] * px + m[2] * py + m[4], Y = m[1] * px + m[3] * py + m[5];
            x0 = Math.min(x0, X);
            y0 = Math.min(y0, Y);
            x1 = Math.max(x1, X);
            y1 = Math.max(y1, Y);
        };
        let skip = 0;
        for (const [, close, tag, attrs, self] of fragment.matchAll(/<(\/?)([a-zA-Z]+)([^>]*?)(\/?)>/g)) {
            if (close) {
                if (tag === 'g' && !skip)
                    stack.pop();
                if (/^(defs|clipPath|mask|pattern|text)$/.test(tag))
                    skip = Math.max(0, skip - 1);
                continue;
            }
            if (/^(defs|clipPath|mask|pattern|text)$/.test(tag)) {
                if (!self)
                    skip++;
                continue;
            }
            if (skip)
                continue;
            const m = mul(stack[stack.length - 1], parseTransform((_a = attrs.match(/\stransform="([^"]*)"/)) === null || _a === void 0 ? void 0 : _a[1]));
            if (tag === 'g') {
                if (!self)
                    stack.push(m);
                continue;
            }
            const sw = num(attrs, 'stroke-width') / 2;
            const box = (bx, by, bw, bh) => { add(m, bx, by); add(m, bx + bw, by); add(m, bx, by + bh); add(m, bx + bw, by + bh); };
            if (tag === 'rect')
                box(num(attrs, 'x') - sw, num(attrs, 'y') - sw, num(attrs, 'width') + 2 * sw, num(attrs, 'height') + 2 * sw);
            else if (tag === 'circle') {
                const r = num(attrs, 'r') + sw;
                box(num(attrs, 'cx') - r, num(attrs, 'cy') - r, 2 * r, 2 * r);
            }
            else if (tag === 'ellipse') {
                const rx = num(attrs, 'rx') + sw, ry = num(attrs, 'ry') + sw;
                box(num(attrs, 'cx') - rx, num(attrs, 'cy') - ry, 2 * rx, 2 * ry);
            }
            else if (tag === 'line') {
                add(m, num(attrs, 'x1'), num(attrs, 'y1'));
                add(m, num(attrs, 'x2'), num(attrs, 'y2'));
            }
            else if (tag === 'polygon' || tag === 'polyline') {
                const p = ((_c = (_b = attrs.match(/\spoints="([^"]*)"/)) === null || _b === void 0 ? void 0 : _b[1]) !== null && _c !== void 0 ? _c : '').trim().split(/[\s,]+/).map(Number);
                for (let k = 0; k + 1 < p.length; k += 2)
                    add(m, p[k], p[k + 1]);
            }
            else if (tag === 'path')
                for (const [px, py] of pathPoints((_e = (_d = attrs.match(/\sd="([^"]*)"/)) === null || _d === void 0 ? void 0 : _d[1]) !== null && _e !== void 0 ? _e : ''))
                    add(m, px, py);
        }
        if (!isFinite(x0))
            return null;
        x0 = Math.max(-40, x0);
        y0 = Math.max(-40, y0);
        x1 = Math.min(440, x1);
        y1 = Math.min(340, y1);
        return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
    }
    const ease = {
        linear: (f) => f,
        in: (f) => f * f,
        out: (f) => 1 - (1 - f) * (1 - f),
        inOut: (f) => (f < 0.5 ? 2 * f * f : 1 - Math.pow(-2 * f + 2, 2) / 2),
        back: (f) => { const c = 1.7; return 1 + (c + 1) * Math.pow(f - 1, 3) + c * Math.pow(f - 1, 2); },
    };
    class Timeline {
        constructor() {
            this.cues = [];
            this.layers = new Map();
        }
        cue(t, sound) { this.cues.push([Math.round(t), sound]); }
        layer(key, svg, z, origin, start = {}) {
            this.layers.set(key, { svg, z, origin, keys: [{ t: 0, v: Object.assign(Object.assign({}, IDLE), start), e: ease.linear }] });
        }
        last(key) { const l = this.layers.get(key); return l.keys[l.keys.length - 1]; }
        to(keys, t, v, e = ease.inOut) {
            for (const k of [].concat(keys)) {
                const l = this.layers.get(k);
                l.keys.push({ t, v: Object.assign(Object.assign({}, this.last(k).v), v), e });
            }
        }
        hold(keys, t) {
            for (const k of [].concat(keys))
                if (t > this.last(k).t)
                    this.to(k, t, {}, ease.linear);
        }
        set(keys, t, v) {
            for (const k of [].concat(keys)) {
                const lt = this.last(k).t;
                if (t - 1 > lt)
                    this.hold(k, t - 1);
                this.to(k, Math.max(t, lt), v, ease.linear);
            }
        }
        path(keys, t0, dur, fn, n = Math.max(2, Math.round(dur / STEP))) {
            for (const k of [].concat(keys)) {
                this.hold(k, t0);
                const base = this.last(k).v;
                for (let i = 1; i <= n; i++) {
                    const d = fn(i / n), v = Object.assign({}, base);
                    for (const p of Object.keys(d))
                        v[p] = (p === 'sx' || p === 'sy' || p === 'o') ? d[p] : base[p] + d[p];
                    this.layers.get(k).keys.push({ t: t0 + (dur * i) / n, v, e: ease.linear });
                }
            }
        }
        sample(duration) {
            var _a;
            const out = [];
            for (const [key, l] of this.layers) {
                const frames = [], times = [];
                const at = (t) => {
                    let j = 0;
                    while (j < l.keys.length - 1 && l.keys[j + 1].t <= t)
                        j++;
                    const a = l.keys[j], b = l.keys[j + 1];
                    if (!b)
                        return a.v;
                    const f = b.e(Math.min(1, Math.max(0, (t - a.t) / Math.max(1, b.t - a.t))));
                    return { x: a.v.x + (b.v.x - a.v.x) * f, y: a.v.y + (b.v.y - a.v.y) * f, r: a.v.r + (b.v.r - a.v.r) * f, sx: a.v.sx + (b.v.sx - a.v.sx) * f, sy: a.v.sy + (b.v.sy - a.v.sy) * f, o: a.v.o + (b.v.o - a.v.o) * f };
                };
                const jumps = l.keys.flatMap((k, i) => i > 0 && k.t - l.keys[i - 1].t <= 1 ? [[l.keys[i - 1], k]] : []);
                let ji = 0;
                for (let t = 0; t <= duration + 0.1; t += STEP) {
                    while (ji < jumps.length && jumps[ji][1].t <= t) {
                        const [a, b] = jumps[ji++];
                        if (b.t <= ((_a = times[times.length - 1]) !== null && _a !== void 0 ? _a : -1))
                            continue;
                        frames.push(a.v);
                        times.push(b.t);
                        if (b.t < t) {
                            frames.push(b.v);
                            times.push(b.t);
                        }
                    }
                    frames.push(at(t));
                    times.push(t);
                }
                out.push({ key, svg: l.svg, z: l.z, origin: l.origin, frames, times });
                if (l.keys.some((k, i) => i > 0 && k.t < l.keys[i - 1].t))
                    throw new Error(`finale surprise: keys of ${key} out of order`);
            }
            return out;
        }
    }
    const INK = '#1B2340', PAPER = '#FFF8EC';
    const s = (n) => +n.toFixed(1);
    const sizeOf = (b) => Math.min(1.8, Math.max(1, b.w / 150));
    const scaleAt = (k, x, y, inner) => k === 1 ? inner : `<g transform="translate(${s(x)} ${s(y)}) scale(${+k.toFixed(2)}) translate(${s(-x)} ${s(-y)})">${inner}</g>`;
    const rockF = (f, waves = 2, deg = 4) => Math.sin(f * Math.PI * 2 * waves) * deg;
    const aboutCentre = (c, r) => {
        const a = (r * Math.PI) / 180, vy = -c.b.h / 2;
        return { x: -(-Math.sin(a) * vy), y: -(Math.cos(a) * vy - vy) };
    };
    const CATCHES = [
        { name: 'Netz', run: c => {
                const { tl, b, cx, top, bottom } = c;
                const w = b.w + 36, h = b.h + 30, x0 = cx - w / 2, y0 = top - 20;
                let d = `M${s(x0)} ${s(y0 + 10)} Q${s(cx)} ${s(y0 - 16)} ${s(x0 + w)} ${s(y0 + 10)} L${s(x0 + w - 10)} ${s(y0 + h)} Q${s(cx)} ${s(y0 + h + 18)} ${s(x0 + 10)} ${s(y0 + h)} Z`;
                for (let i = 1; i < 7; i++) {
                    const xx = x0 + (w * i) / 7;
                    d += ` M${s(xx)} ${s(y0 + 2)} L${s(xx + (cx - xx) * 0.08)} ${s(y0 + h + 8)}`;
                }
                for (let j = 1; j < 5; j++) {
                    const yy = y0 + (h * j) / 5;
                    d += ` M${s(x0 + 4)} ${s(yy)} Q${s(cx)} ${s(yy + 10)} ${s(x0 + w - 4)} ${s(yy)}`;
                }
                tl.layer('net', `<path d="${d}" fill="rgba(27,35,64,.08)" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/><line x1="${s(cx)}" y1="${s(y0 - 6)}" x2="${s(cx)}" y2="-420" stroke="${INK}" stroke-width="2.5"/>`, 'front', [cx, bottom], { y: -(bottom + 60) });
                let t = c.t;
                tl.cue(t, 'drop');
                tl.cue(t + 800, 'thud');
                tl.hold('net', t);
                tl.to('net', t + 800, { y: 6 }, ease.in);
                tl.to('net', t + 950, { y: 0 }, ease.out);
                t += 950;
                tl.path('hero', t, 700, f => ({ sx: 1 - Math.sin(f * Math.PI * 2) * 0.05, sy: 1 + Math.sin(f * Math.PI * 2) * 0.05 }));
                t += 950;
                tl.cue(t + 220, 'lift');
                tl.to(['hero', 'net'], t + 220, { y: 8 }, ease.out);
                tl.to(['hero', 'net'], t + 1500, { y: -(bottom + 90), r: 4 }, ease.in);
                t += 1500;
                tl.set(['hero', 'net'], t, { o: 0 });
                return t;
            } },
        { name: 'UFO', run: c => {
                const { tl, b, cx, top, bottom, w2, d } = c;
                const uy = Math.max(26, top - 70);
                let ufo = `<ellipse cx="${s(cx)}" cy="${s(uy - 6)}" rx="22" ry="18" fill="#BFE6F2" stroke="${INK}" stroke-width="2"/><ellipse cx="${s(cx)}" cy="${s(uy + 4)}" rx="54" ry="14" fill="#9AA2B8" stroke="${INK}" stroke-width="2"/>`;
                for (const k of [-32, -11, 11, 32])
                    ufo += `<circle cx="${s(cx + k)}" cy="${s(uy + 5)}" r="3.5" fill="#F7E58A"/>`;
                tl.layer('ufo', scaleAt(sizeOf(b), cx, uy, ufo), 'front', [cx, uy], { x: -d * 440, y: -170, r: -d * 12 });
                tl.layer('beam', `<polygon points="${s(cx - 22)},${s(uy + 10)} ${s(cx + 22)},${s(uy + 10)} ${s(cx + w2 + 20)},${s(bottom + 6)} ${s(cx - w2 - 20)},${s(bottom + 6)}" fill="#F7E58A"/>`, 'behind', [cx, bottom], { o: 0 });
                let t = c.t;
                tl.cue(t, 'ufo');
                tl.hold('ufo', t);
                tl.to('ufo', t + 1300, { x: 0, y: 0, r: 0 }, ease.out);
                t += 1300;
                tl.cue(t, 'beam');
                tl.hold('beam', t);
                tl.to('beam', t + 400, { o: 0.55 });
                t += 450;
                tl.path('hero', t, 1500, f => { const k = ease.in(f); return { y: -(bottom - uy - 4) * k, x: Math.sin(f * Math.PI * 3) * 4, sx: 1 - 0.92 * k, sy: 1 - 0.92 * k, o: 1 - Math.max(0, (f - 0.8) * 5) }; });
                t += 1500;
                tl.hold('beam', t);
                tl.to('beam', t + 300, { o: 0 });
                t += 300;
                tl.cue(t + 200, 'whoosh');
                tl.hold('ufo', t);
                tl.to('ufo', t + 200, { y: 8 }, ease.out);
                tl.to('ufo', t + 1000, { x: d * 470, y: -150, r: d * 10 }, ease.in);
                t += 1000;
                return t;
            } },
        { name: 'Luftballons', run: c => {
                const { tl, cx, top, bottom } = c;
                const cols = ['#E2683C', '#3B5BDB', '#2E9E6A'];
                cols.forEach((col, i) => {
                    const bx = cx + (i - 1) * 26, by = Math.max(34, top - 70) - (i === 1 ? 14 : 0) + (i === 1 && top - 70 < 34 ? 14 : 0);
                    tl.layer(`balloon${i}`, `<path d="M${s(bx)} ${s(by + 22)} Q${s(bx + (i - 1) * 4 + 6)} ${s((by + top) / 2 + 12)} ${s(cx)} ${s(top + 4)}" fill="none" stroke="${INK}" stroke-width="1.5"/><ellipse cx="${s(bx)}" cy="${s(by)}" rx="17" ry="21" fill="${col}" stroke="${INK}" stroke-width="2"/><ellipse cx="${s(bx - 6)}" cy="${s(by - 8)}" rx="4" ry="6" fill="#fff" opacity=".5"/>`, 'front', [cx, top + 4], { sx: 0, sy: 0 });
                });
                let t = c.t;
                cols.forEach((_, i) => { const k = `balloon${i}`; tl.cue(t + i * 350, 'pop'); tl.hold(k, t + i * 350); tl.to(k, t + i * 350 + 420, { sx: 1.1, sy: 1.1 }, ease.out); tl.to(k, t + i * 350 + 600, { sx: 1, sy: 1 }); });
                t += 1500;
                const all = ['hero', 'balloon0', 'balloon1', 'balloon2'];
                tl.cue(t, 'lift');
                tl.path(all, t, 2600, f => ({ y: -(bottom + 160) * ease.in(f) - Math.sin(f * Math.PI) * 10, x: Math.sin(f * Math.PI * 2) * 10, r: rockF(f, 1.5, 4) }));
                t += 2600;
                return t;
            } },
        { name: 'Loch', run: c => {
                const { tl, cx, bottom, w2, d } = c;
                tl.layer('hole', `<ellipse cx="${s(cx)}" cy="${s(bottom - 2)}" rx="${s(w2 + 12)}" ry="13" fill="#10162B"/>`, 'behind', [cx, bottom - 2], { sx: 0, sy: 0 });
                let t = c.t;
                tl.cue(t, 'pop');
                tl.hold('hole', t);
                tl.to('hole', t + 600, { sx: 1, sy: 1 }, ease.back);
                t += 650;
                tl.cue(t + 330, 'gulp');
                tl.hold('hero', t);
                tl.to('hero', t + 330, { y: -12, sx: 0.95, sy: 1.05 }, ease.out);
                tl.to('hero', t + 770, { y: 6, r: d * 6, sx: 0.8, sy: 0.6 }, ease.in);
                tl.to('hero', t + 1100, { y: 12, r: d * 10, sx: 0.05, sy: 0, o: 0 }, ease.in);
                t += 1350;
                tl.hold('hole', t);
                tl.to('hole', t + 450, { sx: 0, sy: 0 }, ease.in);
                t += 450;
                return t;
            } },
        { name: 'Adler', run: c => {
                const { tl, cx, top, d } = c;
                const ex = cx, ey = top - 26;
                const bird = `<path d="M${s(ex - 70)} ${s(ey - 8)} Q${s(ex - 34)} ${s(ey - 44)} ${s(ex - 6)} ${s(ey - 4)} Q${s(ex + 34)} ${s(ey - 44)} ${s(ex + 70)} ${s(ey - 8)} Q${s(ex + 30)} ${s(ey - 14)} ${s(ex)} ${s(ey + 6)} Q${s(ex - 30)} ${s(ey - 14)} ${s(ex - 70)} ${s(ey - 8)} Z" fill="#7A4E2D" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/>` +
                    `<ellipse cx="${s(ex)}" cy="${s(ey)}" rx="15" ry="22" fill="#8C5A33" stroke="${INK}" stroke-width="2"/><circle cx="${s(ex + d * 4)}" cy="${s(ey - 20)}" r="10" fill="${PAPER}" stroke="${INK}" stroke-width="2"/>` +
                    `<path d="M${s(ex + d * 12)} ${s(ey - 22)} l${d * 9} 4 l${-d * 9} 3 Z" fill="#E8B04B" stroke="${INK}" stroke-width="1.5"/><circle cx="${s(ex + d * 7)}" cy="${s(ey - 23)}" r="2" fill="${INK}"/>` +
                    `<path d="M${s(ex - 7)} ${s(ey + 20)} l-3 12 M${s(ex + 7)} ${s(ey + 20)} l3 12" stroke="#E8B04B" stroke-width="3" stroke-linecap="round" fill="none"/>`;
                tl.layer('eagle', scaleAt(sizeOf(c.b), ex, ey, bird), 'front', [ex, ey], { x: -d * 360, y: -230, r: d * 20 });
                let t = c.t;
                tl.cue(t, 'wings');
                tl.path('eagle', t, 1500, f => { const k = ease.out(f); return { x: d * 360 * k, y: 230 * k, r: -d * 20 * k, sy: 1 - Math.abs(Math.sin(f * Math.PI * 4)) * 0.3 }; });
                t += 1500;
                tl.path('hero', t, 400, f => ({ y: -6 * Math.sin(f * Math.PI) }));
                t += 450;
                const away = (f) => { const k = ease.in(f); return { x: d * 420 * k, y: -(c.bottom + 120) * k, r: -d * 8 * Math.sin(f * Math.PI) }; };
                tl.cue(t, 'wings');
                tl.path('hero', t, 1900, away);
                tl.path('eagle', t, 1900, f => (Object.assign(Object.assign({}, away(f)), { sy: 1 - Math.abs(Math.sin(f * Math.PI * 6)) * 0.35 })));
                t += 1900;
                return t;
            } },
        { name: 'Magnet', run: c => {
                const { tl, cx, top, bottom } = c;
                const my = Math.max(30, top - 64);
                tl.layer('magnet', scaleAt(sizeOf(c.b), cx, my, `<path d="M${s(cx - 34)} ${s(my - 50)} V${s(my - 4)} a34 34 0 0 0 68 0 V${s(my - 50)} H${s(cx + 14)} V${s(my - 4)} a14 14 0 0 1 -28 0 V${s(my - 50)} Z" fill="#E2683C" stroke="${INK}" stroke-width="2.5" stroke-linejoin="round"/><rect x="${s(cx - 34)}" y="${s(my - 50)}" width="20" height="16" fill="#D8DCE6" stroke="${INK}" stroke-width="2.5"/><rect x="${s(cx + 14)}" y="${s(my - 50)}" width="20" height="16" fill="#D8DCE6" stroke="${INK}" stroke-width="2.5"/>`), 'front', [cx, my], { y: -(my + 120), r: 180 });
                tl.layer('zap', `<path d="M${s(cx - 46)} ${s(my + 20)} l-10 8 l8 2 l-10 10 M${s(cx + 46)} ${s(my + 20)} l10 8 l-8 2 l10 10 M${s(cx)} ${s(my + 44)} l-4 10 l6 0 l-4 10" stroke="#F7E58A" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round"/>`, 'front', [cx, my], { o: 0, r: 180 });
                let t = c.t;
                tl.cue(t, 'drop');
                tl.hold('magnet', t);
                tl.to('magnet', t + 1100, { y: 0 }, ease.out);
                t += 1150;
                tl.cue(t, 'zap');
                tl.path('zap', t, 900, f => ({ o: Math.sin(f * Math.PI * 6) > 0 ? 1 : 0 }));
                tl.path('hero', t, 900, f => ({ x: Math.sin(f * Math.PI * 14) * 3 * f, r: Math.sin(f * Math.PI * 10) * 2 }));
                t += 900;
                tl.hold('zap', t);
                tl.to('zap', t + 100, { o: 0 });
                tl.cue(t + 450, 'clank');
                tl.hold('hero', t);
                tl.to('hero', t + 450, { y: -(bottom - my - 34 - 10), sx: 0.9, sy: 1.1 }, ease.in);
                tl.to('hero', t + 600, { sx: 1, sy: 1 });
                t += 900;
                tl.cue(t, 'lift');
                tl.path(['magnet', 'hero'], t, 1300, f => ({ y: -(bottom + 160) * ease.in(f) }));
                t += 1300;
                return t;
            } },
        { name: 'Rakete', run: c => {
                const { tl, b, cx, top, bottom } = c;
                const rh = Math.max(70, b.h * 0.9), rx = cx, ry = bottom - 6;
                tl.layer('rocket', `<path d="M${s(rx - 14)} ${s(ry)} V${s(ry - rh + 22)} Q${s(rx)} ${s(ry - rh - 6)} ${s(rx + 14)} ${s(ry - rh + 22)} V${s(ry)} Z" fill="#D8DCE6" stroke="${INK}" stroke-width="2.5"/><path d="M${s(rx - 14)} ${s(ry - 18)} l-12 18 h12 Z M${s(rx + 14)} ${s(ry - 18)} l12 18 h-12 Z" fill="#E2683C" stroke="${INK}" stroke-width="2" stroke-linejoin="round"/><circle cx="${s(rx)}" cy="${s(ry - rh + 34)}" r="6" fill="#7CC4F4" stroke="${INK}" stroke-width="2"/>`, 'behind', [rx, ry], { sx: 0, sy: 0 });
                tl.layer('flame', `<path d="M${s(rx - 10)} ${s(ry + 2)} Q${s(rx)} ${s(ry + 40)} ${s(rx + 10)} ${s(ry + 2)} Z" fill="#E8B04B"/><path d="M${s(rx - 5)} ${s(ry + 2)} Q${s(rx)} ${s(ry + 24)} ${s(rx + 5)} ${s(ry + 2)} Z" fill="#E2683C"/>`, 'behind', [rx, ry + 2], { sx: 0, sy: 0 });
                let t = c.t;
                tl.cue(t, 'pop');
                tl.hold('rocket', t);
                tl.to('rocket', t + 600, { sx: 1, sy: 1 }, ease.back);
                t += 700;
                tl.cue(t, 'ignite');
                tl.path('flame', t, 1100, f => ({ sx: 0.8 + Math.random() * 0.4 * Math.min(1, f * 4), sy: Math.min(1, f * 3) * (0.7 + Math.random() * 0.5) }));
                tl.path(['hero', 'rocket'], t, 1100, f => ({ x: Math.sin(f * Math.PI * 22) * 2.5 * f, y: 0 }));
                t += 1100;
                tl.cue(t, 'launch');
                tl.path(['hero', 'rocket'], t, 1200, f => ({ y: -(bottom + 140) * ease.in(f), x: 0 }));
                tl.path('flame', t, 1200, f => ({ y: -(bottom + 140) * ease.in(f), sx: 1, sy: 1.2 + Math.random() * 0.6 }));
                t += 1200;
                void top;
                return t;
            } },
        { name: 'Seifenblase', run: c => {
                const { tl, b, cx, bottom } = c;
                const r = Math.max(b.w, b.h) / 2 + 16, cy = bottom - b.h / 2;
                tl.layer('bubble', `<circle cx="${s(cx)}" cy="${s(cy)}" r="${s(r)}" fill="#BFE6F2" fill-opacity=".25" stroke="#7CC4F4" stroke-width="2.5"/><path d="M${s(cx - r * 0.6)} ${s(cy - r * 0.35)} Q${s(cx - r * 0.5)} ${s(cy - r * 0.7)} ${s(cx - r * 0.15)} ${s(cy - r * 0.75)}" stroke="#fff" stroke-width="4" fill="none" stroke-linecap="round" opacity=".8"/>`, 'front', [cx, bottom], { sx: 0, sy: 0 });
                let t = c.t;
                tl.cue(t, 'bubble');
                tl.hold('bubble', t);
                tl.to('bubble', t + 900, { sx: 1, sy: 1 }, ease.back);
                t += 1000;
                tl.path('bubble', t, 500, f => ({ sx: 1 + Math.sin(f * Math.PI * 2) * 0.04, sy: 1 - Math.sin(f * Math.PI * 2) * 0.04 }));
                t += 500;
                tl.cue(t + 200, 'lift');
                tl.path(['hero', 'bubble'], t, 3000, f => ({ y: -(bottom + 40) * ease.inOut(f), x: Math.sin(f * Math.PI * 3) * 26 }));
                t += 3000;
                return t;
            } },
        { name: 'Wirbelsturm', run: c => {
                const { tl, b, cx, bottom, d } = c;
                const h = Math.max(120, b.h + 60), w = Math.max(70, b.w * 0.7);
                let tw = '';
                for (let i = 0; i < 6; i++) {
                    const f = i / 5, yy = bottom - h * f, rw = w * (0.25 + 0.75 * f);
                    tw += `<ellipse cx="${s(cx + Math.sin(i) * 6)}" cy="${s(yy)}" rx="${s(rw)}" ry="${s(10 + 4 * f)}" fill="none" stroke="#9AA2B8" stroke-width="5" opacity=".85"/>`;
                }
                tl.layer('twister', tw, 'front', [cx, bottom], { x: -d * 420 });
                let t = c.t;
                tl.cue(t, 'wind');
                tl.path('twister', t, 1400, f => ({ x: d * 420 * ease.out(f), r: Math.sin(f * Math.PI * 8) * 3 }));
                t += 1400;
                tl.path('hero', t, 1600, f => { const r = 720 * ease.in(f), k = aboutCentre(c, r); return { r, x: k.x, y: k.y - 60 * ease.inOut(f) }; });
                tl.path('twister', t, 1600, f => ({ r: Math.sin(f * Math.PI * 10) * 3 }));
                t += 1600;
                const a0 = aboutCentre(c, 720);
                tl.path('hero', t, 1400, f => { const k = ease.in(f), a = aboutCentre(c, 720 + 540 * f); return { x: d * 460 * k + a.x - a0.x, y: a.y - a0.y - 40 * k, r: 540 * f }; });
                tl.path('twister', t, 1400, f => ({ x: d * 460 * ease.in(f), y: -40 * ease.in(f), r: Math.sin(f * Math.PI * 10) * 3 }));
                t += 1400;
                tl.set('hero', t, { o: 0 });
                return t;
            } },
        { name: 'Angelhaken', run: c => {
                const { tl, cx, top, bottom } = c;
                const hy = top + 6;
                tl.layer('hook', `<line x1="${s(cx)}" y1="-420" x2="${s(cx)}" y2="${s(hy - 14)}" stroke="${INK}" stroke-width="2"/>` + scaleAt(sizeOf(c.b) * 1.4, cx, hy - 14, `<path d="M${s(cx)} ${s(hy - 14)} V${s(hy + 6)} a8 8 0 0 1 -16 0 l-3 -4" fill="none" stroke="#6B7290" stroke-width="3" stroke-linecap="round"/>`), 'front', [cx, hy], { y: -(hy + 60) });
                let t = c.t;
                tl.cue(t, 'drop');
                tl.hold('hook', t);
                tl.to('hook', t + 1100, { y: 4 }, ease.out);
                tl.to('hook', t + 1300, { y: 0 });
                t += 1400;
                for (let k = 0; k < 2; k++) {
                    tl.path(['hero', 'hook'], t, 360, f => ({ y: -14 * Math.sin(f * Math.PI) }));
                    t += 500;
                }
                tl.cue(t, 'reel');
                tl.path(['hero', 'hook'], t, 1000, f => ({ y: -(bottom + 120) * ease.in(f), r: Math.sin(f * Math.PI * 3) * 6 }));
                t += 1000;
                return t;
            } },
    ];
    const RETURNS = [
        { name: 'Fallschirm', run: c => {
                const { tl, cx, top, bottom, d } = c;
                const py = top - 64;
                tl.layer('chute', `<path d="M${s(cx - 56)} ${s(py)} Q${s(cx)} ${s(py - 66)} ${s(cx + 56)} ${s(py)} Q${s(cx + 28)} ${s(py - 10)} ${s(cx)} ${s(py)} Q${s(cx - 28)} ${s(py - 10)} ${s(cx - 56)} ${s(py)} Z" fill="#E2683C" stroke="${INK}" stroke-width="2"/><path d="M${s(cx - 56)} ${s(py)} L${s(cx - 14)} ${s(top + 6)} M${s(cx)} ${s(py)} L${s(cx)} ${s(top + 2)} M${s(cx + 56)} ${s(py)} L${s(cx + 14)} ${s(top + 6)}" stroke="${INK}" stroke-width="1.4" fill="none"/>`, 'front', [cx, bottom], { o: 0 });
                let t = c.t;
                tl.set(['hero', 'chute'], t, { x: 0, y: -(bottom + 100), r: 0, sx: 1, sy: 1, o: 1 });
                tl.cue(t, 'flutter');
                tl.cue(t + 3000, 'thud');
                tl.path(['hero', 'chute'], t + 2, 3000, f => ({ x: Math.sin(f * Math.PI * 3) * 14 * (1 - f), y: (bottom + 100) * ease.out(f), r: Math.sin(f * Math.PI * 3) * 8 * (1 - f) }));
                t += 3000;
                tl.path('hero', t, 350, f => ({ sx: 1 + Math.sin(f * Math.PI) * 0.06, sy: 1 - Math.sin(f * Math.PI) * 0.08 }));
                tl.hold('chute', t);
                tl.to('chute', t + 700, { x: d * 40, y: 20, r: d * 70, sx: 0.8, sy: 0.3, o: 0 }, ease.in);
                t += 700;
                return t;
            } },
        { name: 'Aus dem Loch', run: c => {
                const { tl, cx, bottom, w2 } = c;
                tl.layer('hole2', `<ellipse cx="${s(cx)}" cy="${s(bottom - 2)}" rx="${s(w2 + 12)}" ry="13" fill="#10162B"/>`, 'behind', [cx, bottom - 2], { sx: 0, sy: 0 });
                let t = c.t;
                tl.set('hero', t, { x: 0, y: 10, r: 0, sx: 0.3, sy: 0, o: 0 });
                tl.cue(t, 'pop');
                tl.hold('hole2', t);
                tl.to('hole2', t + 600, { sx: 1, sy: 1 }, ease.back);
                t += 600;
                tl.cue(t, 'boing');
                tl.cue(t + 1100, 'thud');
                tl.set('hero', t, { o: 1 });
                tl.to('hero', t + 590, { y: -70, sx: 0.9, sy: 1.15 }, ease.out);
                tl.to('hero', t + 720, { y: -80, sx: 1, sy: 1 });
                tl.to('hero', t + 1100, { y: 0, sx: 1.1, sy: 0.88 }, ease.in);
                tl.to('hero', t + 1300, { sx: 1, sy: 1 });
                t += 1300;
                tl.hold('hole2', t);
                tl.to('hole2', t + 400, { sx: 0, sy: 0 }, ease.in);
                t += 400;
                return t;
            } },
        { name: 'Wolke', run: c => {
                const { tl, cx, bottom, w2, d, back } = c;
                let cl = '';
                const puffs = [[-w2 * 0.7, 4, 18], [-w2 * 0.3, -6, 24], [w2 * 0.15, -8, 26], [w2 * 0.6, 2, 20], [0, 8, 22]];
                for (const [dx, dy, r] of puffs)
                    cl += `<circle cx="${s(cx + dx)}" cy="${s(bottom + 4 + dy)}" r="${r}" fill="${PAPER}" stroke="${INK}" stroke-width="2"/>`;
                for (const [dx, dy, r] of puffs)
                    cl += `<circle cx="${s(cx + dx)}" cy="${s(bottom + 4 + dy)}" r="${r - 1.5}" fill="${PAPER}"/>`;
                tl.layer('cloud', cl, 'front', [cx, bottom], { o: 0 });
                let t = c.t;
                tl.set(['hero', 'cloud'], t, { x: back, y: -40, r: 0, sx: 1, sy: 1, o: 1 });
                tl.cue(t, 'arrive');
                tl.path(['hero', 'cloud'], t + 2, 2600, f => ({ x: -back * ease.out(f), y: Math.sin(f * Math.PI * 3) * 6 }));
                t += 2600;
                tl.hold(['hero', 'cloud'], t);
                tl.to(['hero', 'cloud'], t + 700, { y: -12 });
                t += 700;
                tl.cue(t + 300, 'thud');
                tl.to('hero', t + 300, { y: 0, sx: 1.05, sy: 0.93 }, ease.in);
                tl.to('hero', t + 500, { sx: 1, sy: 1 });
                tl.hold('cloud', t);
                tl.to('cloud', t + 1600, { y: -250, o: 0 }, ease.in);
                t += 1600;
                void d;
                return t;
            } },
        { name: 'Geschenk', run: c => {
                const { tl, b, cx, bottom } = c;
                const bw = Math.max(60, b.w * 0.7), bh = Math.max(44, b.h * 0.45), bx = cx - bw / 2, by = bottom - bh;
                tl.layer('box', `<rect x="${s(bx)}" y="${s(by)}" width="${s(bw)}" height="${s(bh)}" fill="#3B5BDB" stroke="${INK}" stroke-width="2.5"/><rect x="${s(cx - 7)}" y="${s(by)}" width="14" height="${s(bh)}" fill="#E8B04B"/>`, 'front', [cx, bottom], { y: -(bottom + 80) });
                tl.layer('lid', `<rect x="${s(bx - 6)}" y="${s(by - 14)}" width="${s(bw + 12)}" height="16" fill="#3B5BDB" stroke="${INK}" stroke-width="2.5"/><rect x="${s(cx - 7)}" y="${s(by - 14)}" width="14" height="16" fill="#E8B04B"/><path d="M${s(cx)} ${s(by - 14)} q-16 -18 -22 -4 q4 8 22 4 q16 -18 22 -4 q-4 8 -22 4" fill="#E8B04B" stroke="${INK}" stroke-width="2"/>`, 'front', [cx, by - 6], { y: -(bottom + 80) });
                let t = c.t;
                tl.set('hero', t, { x: 0, y: 0, r: 0, sx: 0.3, sy: 0.3, o: 0 });
                tl.cue(t, 'drop');
                tl.cue(t + 900, 'thud');
                tl.hold(['box', 'lid'], t);
                tl.to(['box', 'lid'], t + 900, { y: 0 }, ease.in);
                t += 900;
                tl.path(['box', 'lid'], t, 300, f => ({ y: -10 * Math.sin(f * Math.PI) }));
                t += 700;
                tl.cue(t, 'rattle');
                tl.path('box', t, 600, f => ({ x: Math.sin(f * Math.PI * 8) * 3 }));
                t += 600;
                tl.cue(t, 'pop');
                tl.cue(t + 1100, 'thud');
                tl.hold('lid', t);
                tl.to('lid', t + 600, { y: -160, x: 50, r: 40, o: 0 }, ease.out);
                tl.hold('hero', t);
                tl.to('hero', t + 2, { o: 1 });
                tl.to('hero', t + 500, { y: -bh - 20, sx: 1, sy: 1.08 }, ease.out);
                t += 600;
                tl.hold('box', t);
                tl.to('box', t + 500, { sx: 0, sy: 0, o: 0 }, ease.in);
                tl.to('hero', t + 500, { y: 0, sx: 1.08, sy: 0.9 }, ease.in);
                tl.to('hero', t + 700, { sx: 1, sy: 1 });
                t += 700;
                return t;
            } },
        { name: 'Zauberwolke', run: c => {
                const { tl, b, cx, bottom } = c;
                const cy = bottom - b.h / 2, R = Math.max(b.w, b.h) / 2;
                let p = '';
                for (let i = 0; i < 7; i++) {
                    const a = (i / 7) * Math.PI * 2;
                    p += `<circle cx="${s(cx + Math.cos(a) * R * 0.55)}" cy="${s(cy + Math.sin(a) * R * 0.45)}" r="${s(R * 0.42)}" fill="#E6E2F2"/>`;
                }
                p += `<circle cx="${s(cx)}" cy="${s(cy)}" r="${s(R * 0.5)}" fill="#E6E2F2"/>`;
                let st = '';
                for (let i = 0; i < 6; i++) {
                    const a = (i / 6) * Math.PI * 2 + 0.3, x = cx + Math.cos(a) * R * 1.05, y = cy + Math.sin(a) * R * 0.85, k = 7;
                    st += `<path d="M${s(x)} ${s(y - k)} L${s(x + k * 0.3)} ${s(y - k * 0.3)} L${s(x + k)} ${s(y)} L${s(x + k * 0.3)} ${s(y + k * 0.3)} L${s(x)} ${s(y + k)} L${s(x - k * 0.3)} ${s(y + k * 0.3)} L${s(x - k)} ${s(y)} L${s(x - k * 0.3)} ${s(y - k * 0.3)} Z" fill="#E8B04B"/>`;
                }
                tl.layer('puff', p, 'front', [cx, cy], { sx: 0, sy: 0 });
                tl.layer('stars', st, 'front', [cx, cy], { o: 0, sx: 0.6, sy: 0.6 });
                let t = c.t;
                tl.set('hero', t, { x: 0, y: 0, r: 0, sx: 1, sy: 1, o: 0 });
                tl.cue(t, 'poof');
                tl.hold(['puff', 'stars'], t);
                tl.to('puff', t + 500, { sx: 1.1, sy: 1.1 }, ease.back);
                tl.to('stars', t + 500, { o: 1, sx: 1.1, sy: 1.1, r: 30 }, ease.out);
                t += 500;
                tl.path('puff', t, 700, f => ({ sx: 1.1 + Math.sin(f * Math.PI * 4) * 0.05, sy: 1.1 - Math.sin(f * Math.PI * 4) * 0.05 }));
                tl.path('stars', t, 700, f => ({ r: 50 * f }));
                t += 700;
                tl.cue(t, 'pop');
                tl.set('hero', t, { o: 1 });
                tl.hold(['puff', 'stars'], t);
                tl.to('puff', t + 900, { sx: 1.7, sy: 1.7, o: 0 }, ease.out);
                tl.to('stars', t + 900, { sx: 1.8, sy: 1.8, o: 0, r: 120 }, ease.out);
                t += 900;
                return t;
            } },
        { name: 'Kanone', run: c => {
                const { tl, cx, bottom, d, b } = c;
                const side = -d, kx = side < 0 ? 26 : 374, ky = 262;
                tl.layer('cannon', `<g transform="rotate(${side < 0 ? -30 : 30} ${kx} ${ky})"><rect x="${s(kx - 30)}" y="${s(ky - 13)}" width="60" height="26" rx="10" fill="#4A5068" stroke="${INK}" stroke-width="2.5" transform="${side < 0 ? '' : `scale(-1 1) translate(${-2 * kx} 0)`}"/></g><circle cx="${s(kx - side * 8)}" cy="${s(ky + 12)}" r="14" fill="#7A4E2D" stroke="${INK}" stroke-width="2.5"/>`, 'front', [kx, ky], { x: side * 120 });
                tl.layer('smoke', `<circle cx="${s(kx - side * 34)}" cy="${s(ky - 22)}" r="14" fill="#E6E2F2"/><circle cx="${s(kx - side * 46)}" cy="${s(ky - 34)}" r="11" fill="#E6E2F2"/><circle cx="${s(kx - side * 26)}" cy="${s(ky - 38)}" r="9" fill="#E6E2F2"/>`, 'front', [kx - side * 34, ky - 26], { o: 0, sx: 0.3, sy: 0.3 });
                let t = c.t;
                tl.cue(t + 650, 'clank');
                tl.hold('cannon', t);
                tl.to('cannon', t + 700, { x: 0 }, ease.out);
                t += 900;
                tl.cue(t, 'boom');
                tl.cue(t + 1300, 'thud');
                tl.path('cannon', t, 200, f => ({ x: side * 10 * Math.sin(f * Math.PI) }));
                tl.hold('smoke', t);
                tl.to('smoke', t + 250, { o: 1, sx: 1, sy: 1 }, ease.out);
                tl.to('smoke', t + 1200, { o: 0, sx: 1.6, sy: 1.6, y: -30 }, ease.out);
                const sx0 = kx - side * 30 - cx, sy0 = ky - bottom - 10;
                tl.set('hero', t, { x: sx0, y: sy0, r: 0, sx: 0.7, sy: 0.7, o: 1 });
                tl.path('hero', t + 2, 1300, f => { const r = d * 360 * f, a = aboutCentre(c, r); return { x: -sx0 * f + a.x, y: -sy0 * f - Math.sin(f * Math.PI) * 140 + a.y, r, sx: 0.7 + 0.3 * f, sy: 0.7 + 0.3 * f }; });
                t += 1300;
                tl.path('hero', t, 300, f => ({ sx: 1 + Math.sin(f * Math.PI) * 0.08, sy: 1 - Math.sin(f * Math.PI) * 0.1 }));
                tl.hold('cannon', t);
                tl.to('cannon', t + 800, { x: side * 140 }, ease.in);
                t += 800;
                void b;
                return t;
            } },
        { name: 'Trampolin', run: c => {
                const { tl, b, cx, bottom } = c;
                const tw = Math.max(80, b.w * 0.9);
                tl.layer('tramp', `<path d="M${s(cx - tw / 2 + 8)} ${s(bottom + 4)} l-8 22 M${s(cx + tw / 2 - 8)} ${s(bottom + 4)} l8 22" stroke="${INK}" stroke-width="3" stroke-linecap="round"/><ellipse cx="${s(cx)}" cy="${s(bottom + 2)}" rx="${s(tw / 2)}" ry="8" fill="#2E9E6A" stroke="${INK}" stroke-width="2.5"/>`, 'behind', [cx, bottom + 2], { sx: 0, sy: 0 });
                let t = c.t;
                tl.set('hero', t, { x: 0, y: -(bottom + 60), r: 0, sx: 1, sy: 1, o: 1 });
                tl.cue(t, 'pop');
                tl.hold('tramp', t);
                tl.to('tramp', t + 400, { sx: 1, sy: 1 }, ease.back);
                const hops = [bottom + 60, 120, 60];
                hops.forEach((h, i) => {
                    if (i > 0) {
                        tl.hold('hero', t);
                        tl.to('hero', t + 330 + i * -40, { y: -h, sx: 0.95, sy: 1.06 }, ease.out);
                        t += 330 - i * 40;
                    }
                    tl.hold('hero', t);
                    tl.to('hero', t + 450 - i * 60, { y: 6, sx: 1, sy: 1 }, ease.in);
                    t += 450 - i * 60;
                    tl.cue(t, 'boing');
                    tl.path('tramp', t, 260, f => ({ sy: 1 - Math.sin(f * Math.PI) * 0.6 }));
                    tl.path('hero', t, 260, f => ({ sx: 1 + Math.sin(f * Math.PI) * 0.08, sy: 1 - Math.sin(f * Math.PI) * 0.1, y: 6 + Math.sin(f * Math.PI) * 4 }));
                    t += 260;
                });
                tl.hold('hero', t);
                tl.to('hero', t + 200, { y: 0 });
                tl.hold('tramp', t);
                tl.to('tramp', t + 500, { sx: 0, sy: 0 }, ease.in);
                t += 500;
                return t;
            } },
        { name: 'Seil', run: c => {
                const { tl, cx, top, bottom } = c;
                tl.layer('rope', `<line x1="${s(cx)}" y1="-420" x2="${s(cx)}" y2="${s(top + 4)}" stroke="#7A4E2D" stroke-width="3"/><circle cx="${s(cx)}" cy="${s(top + 4)}" r="4" fill="none" stroke="#6B7290" stroke-width="2.5"/>`, 'front', [cx, top], { o: 0 });
                let t = c.t;
                tl.set(['hero', 'rope'], t, { x: 0, y: -(bottom + 30), r: 0, sx: 1, sy: 1, o: 1 });
                tl.cue(t, 'drop');
                tl.cue(t + 2600, 'thud');
                tl.path(['hero', 'rope'], t + 2, 2600, f => ({ y: (bottom + 30) * ease.out(f), r: Math.sin(f * Math.PI * 3) * 10 * (1 - f) }));
                t += 2700;
                tl.path('hero', t, 300, f => ({ sx: 1 + Math.sin(f * Math.PI) * 0.05, sy: 1 - Math.sin(f * Math.PI) * 0.07 }));
                tl.cue(t + 200, 'lift');
                tl.hold('rope', t + 200);
                tl.to('rope', t + 1200, { y: -(bottom + 60) }, ease.in);
                t += 1200;
                return t;
            } },
    ];
    const CATCH_COUNT = CATCHES.length;
    const RETURN_COUNT = RETURNS.length;
    const CATCH_NAMES = CATCHES.map(p => p.name);
    const RETURN_NAMES = RETURNS.map(p => p.name);
    function slotCombo(slot) {
        const n = CATCHES.length * RETURNS.length, i = ((Math.round(slot) % n) + n) % n;
        const c = i % CATCHES.length, q = Math.floor(i / CATCHES.length);
        return [c, (q + c) % RETURNS.length];
    }
    function buildScene(split, combo) {
        const { box: b, dir } = split;
        const tl = new Timeline();
        const cx = b.x + b.w / 2, bottom = b.y + b.h, d = dir === 'left' ? -1 : 1;
        const out = d < 0 ? -(b.x + b.w) - 8 : 400 - b.x + 8;
        const back = d < 0 ? 400 - b.x + 8 : -(b.x + b.w) - 8;
        tl.layer('hero', split.hero, 'hero', [cx, bottom]);
        const QUOTE_FADE = 600;
        let t = QUOTE_FADE;
        tl.cue(t + 50, 'zoom');
        tl.path('hero', t, 2600, f => ({ x: out * ease.in(f), r: rockF(f) }));
        t += 2600;
        tl.set('hero', t + 300, { x: back, r: 0 });
        t += 300;
        tl.cue(t, 'arrive');
        tl.path('hero', t, 3000, f => ({ x: -back * ease.out(f), r: rockF(f, 2.5) }));
        t += 3000;
        tl.set('hero', t, { x: 0, r: 0 });
        t += 500;
        const c = { tl, b, cx, cy: b.y + b.h / 2, top: b.y, bottom, w2: b.w / 2, d, t, out, back };
        c.t = CATCHES[combo[0]].run(c) + 700;
        t = RETURNS[combo[1]].run(c);
        tl.set('hero', t + 40, { x: 0, y: 0, r: 0, sx: 1, sy: 1, o: 1 });
        t += 400;
        tl.cue(t, 'shine');
        const duration = t + 800;
        return {
            duration, step: STEP, layers: tl.sample(duration),
            quoteOut: [0, QUOTE_FADE], quoteIn: [t, t + 800],
            names: [CATCHES[combo[0]].name, RETURNS[combo[1]].name],
            sounds: tl.cues.slice().sort((a, b) => a[0] - b[0]),
        };
    }
    const frameTransform = (f, [ox, oy]) => `translate(${s(f.x + ox)} ${s(f.y + oy)}) rotate(${s(f.r)}) scale(${+f.sx.toFixed(3)} ${+f.sy.toFixed(3)}) translate(${s(-ox)} ${s(-oy)})`;
    return { splitHero, buildScene, slotCombo, frameTransform, SURPRISE_SOUNDS, CATCH_NAMES, RETURN_NAMES };
  })());
  // packages/shared-mobile/src/utils/motifSketch.ts
  Object.assign(api, (function () {
    const SHAPES = /<(path|rect|circle|ellipse|polygon|polyline|line)\b([^>]*?)(\/?)>/g;
    const attr = (attrs, name) => {
        const m = attrs.match(new RegExp(`\\s${name}="([^"]*)"`));
        return m ? parseFloat(m[1]) || 0 : 0;
    };
    const dist = (x1, y1, x2, y2) => Math.hypot(x2 - x1, y2 - y1);
    function pathLength(d) {
        var _a;
        const tokens = (_a = d.match(/[a-zA-Z]|-?(?:\d+\.?\d*|\.\d+)(?:e-?\d+)?/g)) !== null && _a !== void 0 ? _a : [];
        let i = 0, cmd = '', x = 0, y = 0, sx = 0, sy = 0, len = 0;
        const num = () => { var _a; return parseFloat((_a = tokens[i++]) !== null && _a !== void 0 ? _a : '0'); };
        while (i < tokens.length) {
            if (/[a-zA-Z]/.test(tokens[i]))
                cmd = tokens[i++];
            const rel = cmd === cmd.toLowerCase(), C = cmd.toUpperCase();
            const pt = () => { const a = num(), b = num(); return rel ? [x + a, y + b] : [a, b]; };
            const to = (nx, ny, extra = 0) => { len += extra || dist(x, y, nx, ny); x = nx; y = ny; };
            if (C === 'Z') {
                to(sx, sy);
                continue;
            }
            if (C === 'M') {
                [x, y] = pt();
                sx = x;
                sy = y;
                cmd = rel ? 'l' : 'L';
                continue;
            }
            if (C === 'L' || C === 'T') {
                const [nx, ny] = pt();
                to(nx, ny);
                continue;
            }
            if (C === 'H') {
                const a = num();
                to(rel ? x + a : a, y);
                continue;
            }
            if (C === 'V') {
                const a = num();
                to(x, rel ? y + a : a);
                continue;
            }
            if (C === 'C') {
                const [ax, ay] = pt(), [bx, by] = pt(), [nx, ny] = pt();
                to(nx, ny, dist(x, y, ax, ay) + dist(ax, ay, bx, by) + dist(bx, by, nx, ny));
                continue;
            }
            if (C === 'S' || C === 'Q') {
                const [ax, ay] = pt(), [nx, ny] = pt();
                to(nx, ny, dist(x, y, ax, ay) + dist(ax, ay, nx, ny));
                continue;
            }
            if (C === 'A') {
                const rx = Math.abs(num()), ry = Math.abs(num());
                num();
                const large = num();
                num();
                const [nx, ny] = pt(), chord = dist(x, y, nx, ny);
                to(nx, ny, large ? Math.max(chord * 1.6, Math.PI * Math.max(rx, ry) * 2) : Math.max(chord * 1.6, chord + 1));
                continue;
            }
            i++;
        }
        return len;
    }
    function shapeLength(tag, attrs) {
        var _a, _b, _c, _d;
        switch (tag) {
            case 'rect': return 2 * (attr(attrs, 'width') + attr(attrs, 'height'));
            case 'circle': return 2 * Math.PI * attr(attrs, 'r');
            case 'ellipse': return 2 * Math.PI * Math.max(attr(attrs, 'rx'), attr(attrs, 'ry'));
            case 'line': return dist(attr(attrs, 'x1'), attr(attrs, 'y1'), attr(attrs, 'x2'), attr(attrs, 'y2'));
            case 'polygon':
            case 'polyline': {
                const p = ((_b = (_a = attrs.match(/\spoints="([^"]*)"/)) === null || _a === void 0 ? void 0 : _a[1]) !== null && _b !== void 0 ? _b : '').trim().split(/[\s,]+/).map(Number);
                let len = 0;
                for (let k = 2; k + 1 < p.length; k += 2)
                    len += dist(p[k - 2], p[k - 1], p[k], p[k + 1]);
                if (tag === 'polygon' && p.length >= 4)
                    len += dist(p[p.length - 2], p[p.length - 1], p[0], p[1]);
                return len;
            }
            default: return pathLength((_d = (_c = attrs.match(/\sd="([^"]*)"/)) === null || _c === void 0 ? void 0 : _c[1]) !== null && _d !== void 0 ? _d : '');
        }
    }
    function motifSketch(xml, color) {
        const lengths = [];
        const template = xml
            .replace(/<defs[\s\S]*?<\/defs>/g, '')
            .replace(/<text[\s\S]*?<\/text>/g, '')
            .replace(/\s(fill|stroke|stroke-width|stroke-dasharray|stroke-dashoffset|opacity|fill-opacity|stroke-opacity|clip-path|mask|filter|style)="[^"]*"/g, '')
            .replace(SHAPES, (_, tag, attrs, close) => {
            const n = lengths.push(Math.max(1, shapeLength(tag, attrs) * 1.15 + 2)) - 1;
            return `<${tag}${attrs} fill="none" stroke="${color}" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"__DASH${n}__${close}>`;
        });
        return progress => template.replace(/__DASH(\d+)__/g, (_, n) => {
            if (progress >= 1)
                return '';
            const len = lengths[+n];
            return ` stroke-dasharray="${len.toFixed(1)} ${len.toFixed(1)}" stroke-dashoffset="${(len * (1 - progress)).toFixed(1)}"`;
        });
    }
    return { motifSketch };
  })());
  api.version = 'acf49d8ae618';
  window.QwissitFinale = api;
})();
