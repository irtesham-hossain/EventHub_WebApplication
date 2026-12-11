/* Certificate page: draws the QR code as SVG with DOM methods (no innerHTML, no outside service). */
document.addEventListener('DOMContentLoaded', () => {
    const box = $('#qr');
    if (!box || typeof qrcode !== 'function') return;
    const qr = qrcode(0, 'M');                 // smallest version that fits, medium error correction
    qr.addData(box.dataset.url);
    qr.make();
    const n = qr.getModuleCount();
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '-2 -2 ' + (n + 4) + ' ' + (n + 4));
    svg.setAttribute('shape-rendering', 'crispEdges');
    const bg = document.createElementNS(ns, 'rect');
    bg.setAttribute('x', -2); bg.setAttribute('y', -2); bg.setAttribute('width', n + 4); bg.setAttribute('height', n + 4); bg.setAttribute('fill', '#fff');
    svg.appendChild(bg);
    let d = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) d += 'M' + c + ' ' + r + 'h1v1h-1z';
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', '#0D0D0D');
    svg.appendChild(path);
    box.appendChild(svg);
});
