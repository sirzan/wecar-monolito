/**
 * Lee el token XSRF fresco de la cookie de Laravel (que Inertia actualiza en
 * cada respuesta tras login/registro) con respaldo en la etiqueta meta csrf-token.
 */
export function readXsrfCookie(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    if (!match?.[1]) {
        return '';
    }

    try {
        return decodeURIComponent(match[1]);
    } catch {
        return match[1];
    }
}

export function readMetaCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

/**
 * Devuelve los headers CSRF más recientes para peticiones fetch autenticadas.
 */
export function csrfHeaders(): Record<string, string> {
    const xsrf = readXsrfCookie();

    if (xsrf) {
        return { 'X-XSRF-TOKEN': xsrf };
    }

    const meta = readMetaCsrfToken();

    return meta ? { 'X-CSRF-TOKEN': meta } : {};
}
