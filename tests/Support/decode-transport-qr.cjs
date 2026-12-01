const fs = require('node:fs');
const ZXing = require(process.argv[2]);
const svgPaths = process.argv.slice(3);

function decodeSvg(svgPath, targetSize = null) {
    const svg = fs.readFileSync(svgPath, 'utf8');
    const intrinsicSize = Number(svg.match(/width="(\d+)px"/)?.[1]);
    const pathData = svg.match(/<path[^>]+d="([^"]+)"/)?.[1];

    if (!intrinsicSize || !pathData) {
        throw new Error(`Unsupported QR SVG structure: ${svgPath}`);
    }

    targetSize ??= intrinsicSize;

    const rgba = new Uint8ClampedArray(targetSize * targetSize * 4);
    for (let index = 0; index < rgba.length; index += 4) {
        rgba[index] = 255;
        rgba[index + 1] = 255;
        rgba[index + 2] = 255;
        rgba[index + 3] = 255;
    }

    const scale = targetSize / intrinsicSize;
    const rectangles = /M([\d.]+),([\d.]+)L([\d.]+),([\d.]+)L([\d.]+),([\d.]+)L([\d.]+),([\d.]+)Z/g;
    for (const match of pathData.matchAll(rectangles)) {
        const [left, top, right, , , bottom] = match.slice(1).map(Number);
        const startX = Math.max(0, Math.ceil(left * scale - 0.5));
        const endX = Math.min(targetSize, Math.ceil(right * scale - 0.5));
        const startY = Math.max(0, Math.ceil(top * scale - 0.5));
        const endY = Math.min(targetSize, Math.ceil(bottom * scale - 0.5));

        for (let y = startY; y < endY; y++) {
            for (let x = startX; x < endX; x++) {
                const pixel = (y * targetSize + x) * 4;
                rgba[pixel] = 0;
                rgba[pixel + 1] = 0;
                rgba[pixel + 2] = 0;
            }
        }
    }

    const canvas = {
        width: targetSize,
        height: targetSize,
        getContext: () => ({ getImageData: () => ({ data: rgba }) }),
    };
    const hints = new Map([
        [ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.QR_CODE]],
        [ZXing.DecodeHintType.TRY_HARDER, false],
    ]);
    const luminanceSource = new ZXing.HTMLCanvasElementLuminanceSource(canvas);
    const bitmap = new ZXing.BinaryBitmap(new ZXing.HybridBinarizer(luminanceSource));

    return new ZXing.MultiFormatReader(false, hints).decode(bitmap).text;
}

const results = svgPaths.map((svgPath) => decodeSvg(svgPath));

process.stdout.write(JSON.stringify(results));
