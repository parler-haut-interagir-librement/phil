// The core of the preview of Image, without Stimulus or the DOM: which previews are painted, and how they are blurred.

/** A tiny image inline in base 64, of a raster type every browser decodes: the only preview painted. */
const PREVIEW = /^data:image\/(?:png|jpeg|gif|webp|avif);base64,[A-Za-z0-9+/]+={0,2}$/;

/** Whether a value is a preview the controller paints. */
export function isPreview(value) {
    return typeof value === 'string' && PREVIEW.test(value);
}

/**
 * The preview blurred, as an inline SVG at the ratio of the image: the tiny image stretched over it under a Gaussian
 * blur, its edges kept opaque, so that the blur does not fade at the borders.
 */
export function blurred(preview, width, height) {
    const ratio = width > 0 && height > 0 ? height / width : 1;
    const box = `0 0 100 ${Math.round(100 * ratio * 100) / 100}`;
    const svg = `<svg xmlns='http://www.w3.org/2000/svg' viewBox='${box}' preserveAspectRatio='none'><filter id='b' color-interpolation-filters='sRGB'><feGaussianBlur stdDeviation='4'/><feComponentTransfer><feFuncA type='discrete' tableValues='1 1'/></feComponentTransfer></filter><image width='100%' height='100%' preserveAspectRatio='none' filter='url(%23b)' href='${preview}'/></svg>`;

    return `url("data:image/svg+xml,${svg.replaceAll('<', '%3C').replaceAll('>', '%3E')}")`;
}
