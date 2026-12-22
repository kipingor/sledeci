import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Applies the company's brand colour to the app theme.
 *
 * Reads the `brand` prop that HandleInertiaRequests already shares and writes
 * the shadcn tokens that drive buttons, links, focus rings and active states
 * (--primary, --primary-foreground, --ring, --sidebar-primary...) as one <style>
 * element. Separate values are written for light and dark mode, and the text
 * colour on top of the brand colour is chosen for readable contrast.
 */

type Brand = { primary?: string | null };
type SharedProps = { brand?: Brand };

const STYLE_ID = 'brand-theme';
const HEX = /^#[0-9a-f]{6}$/i;

const WHITE = '#FFFFFF';
const BLACK = '#000000';
const INK = '#111827';

// Approximate page backgrounds from app.css (oklch 1 and oklch 0.145), for contrast checks.
const LIGHT_BG = '#FFFFFF';
const DARK_BG = '#0A0A0A';

function toRgb(hex: string): [number, number, number] {
    const h = hex.replace('#', '');
    return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
}

function toHex([r, g, b]: [number, number, number]): string {
    return '#' + [r, g, b].map((v) => Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0')).join('');
}

function luminance(hex: string): number {
    const [r, g, b] = toRgb(hex).map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

/** Mix `hex` toward `target` by `amount` (0 to 1). */
function mix(hex: string, target: string, amount: number): string {
    const a = toRgb(hex);
    const b = toRgb(target);
    return toHex([0, 1, 2].map((i) => a[i] + (b[i] - a[i]) * amount) as [number, number, number]);
}

/** White or dark text, whichever reads better on `hex`. */
function textOn(hex: string): string {
    return contrast(hex, WHITE) >= contrast(hex, INK) ? WHITE : INK;
}

export function brandThemeCss(primary: string): string {
    // Light mode: keep the brand colour, only darken it if it would vanish on white.
    let light = primary.toUpperCase();
    for (let i = 0; i < 6 && contrast(light, LIGHT_BG) < 1.5; i++) {
        light = mix(light, BLACK, 0.12);
    }

    // Dark mode: lighten until the colour stands out from the dark background.
    let dark = primary.toUpperCase();
    for (let i = 0; i < 8 && contrast(dark, DARK_BG) < 3; i++) {
        dark = mix(dark, WHITE, 0.15);
    }

    const tokens = (c: string) =>
        `--primary:${c};--primary-foreground:${textOn(c)};--ring:${c};` +
        `--sidebar-primary:${c};--sidebar-primary-foreground:${textOn(c)};--chart-1:${c};`;

    return `:root{${tokens(light)}}\n.dark{${tokens(dark)}}`;
}

export function useBrandTheme(): void {
    const primary = usePage<SharedProps>().props.brand?.primary ?? null;

    useEffect(() => {
        let el = document.getElementById(STYLE_ID) as HTMLStyleElement | null;

        if (!primary || !HEX.test(primary)) {
            el?.remove();
            return;
        }

        if (!el) {
            el = document.createElement('style');
            el.id = STYLE_ID;
            document.head.appendChild(el);
        }
        el.textContent = brandThemeCss(primary);
    }, [primary]);
}

export default useBrandTheme;