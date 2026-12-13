// QR version 4-L, byte mode, one Reed–Solomon block, mask 0.
// Keep the ordinary link as a fallback for URLs beyond the 78-byte capacity.
window.nagQr = function (url) {
    const bytes = new TextEncoder().encode(url);
    if (bytes.length > 78) return '';
    const data = [64 | (bytes.length >> 4)];
    let last = bytes.length;
    for (const byte of bytes) {
        data.push(((last & 15) << 4) | (byte >> 4));
        last = byte;
    }
    data.push((last & 15) << 4);
    for (let pad = 0; data.length < 80; pad++) data.push(pad % 2 ? 17 : 236);

    function multiply(a, b) {
        let product = 0;
        for (; b; b >>= 1) {
            if (b & 1) product ^= a;
            a = (a << 1) ^ (a & 128 ? 0x11d : 0);
        }
        return product;
    }
    let generator = [1];
    for (let i = 0, root = 1; i < 20; i++, root = multiply(root, 2)) {
        generator = [...generator, 0].map((n, j) => n ^ multiply(generator[j - 1] || 0, root));
    }
    const parity = Array(20).fill(0);
    for (const byte of data) {
        const factor = byte ^ parity.shift();
        parity.push(0);
        for (let j = 0; j < 20; j++) parity[j] ^= multiply(factor, generator[j + 1]);
    }
    const words = data.concat(parity);
    const size = 33;
    const grid = Array.from({length: size}, () => Array(size).fill(null));
    for (let i = 0; i < size; i++) grid[6][i] = grid[i][6] = i % 2 === 0;
    function target(x, y, radius) {
        for (let j = -radius; j <= radius; j++) {
            for (let i = -radius; i <= radius; i++) {
                if (grid[y+j]?.[x+i] === undefined) continue;
                const d = Math.max(Math.abs(i), Math.abs(j));
                grid[y+j][x+i] = radius === 4 ? d !== 2 && d !== 4 : d !== 1;
            }
        }
    }
    target(3,3,4);
    target(29,3,4);
    target(3,29,4);
    target(26,26,2);
    const format = i => (0x77c4 >> i) & 1;
    for (let i = 0; i < 15; i++) {
        if (i < 8) {
            grid[i < 6 ? i : i + 1][8] = format(i);
            grid[8][32 - i] = format(i);
        } else {
            grid[8][i === 8 ? 7 : 14 - i] = format(i);
            grid[18 + i][8] = format(i);
        }
    }
    grid[25][8] = true;
    let bit = 0, up = true;
    for (let right = 32; right > 0; right -= 2) {
        if (right === 6) right--;
        for (let row = 0; row < size; row++) {
            const y = up ? 32 - row : row;
            for (const x of [right, right - 1]) {
                if (grid[y][x] !== null) continue;
                const value = (words[bit >> 3] >> (7 - bit % 8)) & 1;
                grid[y][x] = value ^ ((x + y) % 2 === 0);
                bit++;
            }
        }
        up = !up;
    }
    let path = '';
    grid.forEach((row,y) => row.forEach((dark,x) => {
        if (dark) path += `M${x} ${y}h1v1h-1z`;
    }));
    return `<svg viewBox="-4 -4 41 41" role="img" aria-label="QR para unirse a la sala" shape-rendering="crispEdges">
        <rect x="-4" y="-4" width="41" height="41" fill="white"/><path d="${path}" fill="black"/></svg>`;
};
