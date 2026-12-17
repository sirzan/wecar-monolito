import { computed, ref } from 'vue';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export type DevicePlatform = 'ios' | 'android' | 'windows' | 'macos' | 'other';
export type DeviceBrowser = 'safari' | 'chrome' | 'edge' | 'firefox' | 'samsung' | 'other';

const deferred = ref<BeforeInstallPromptEvent | null>(null);
const installed = ref(false);
const standalone = ref(false);
let bound = false;

const detectStandalone = (): boolean => {
    if (typeof window === 'undefined') return false;

    const media = window.matchMedia('(display-mode: standalone)').matches
        || window.matchMedia('(display-mode: minimal-ui)').matches
        || window.matchMedia('(display-mode: fullscreen)').matches;
    const iosStandalone = (window.navigator as Navigator & { standalone?: boolean }).standalone === true;

    return media || iosStandalone;
};

function bind() {
    if (bound || typeof window === 'undefined') {
        return;
    }

    bound = true;
    standalone.value = detectStandalone();

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred.value = event as BeforeInstallPromptEvent;
    });

    window.addEventListener('appinstalled', () => {
        installed.value = true;
        standalone.value = true;
        deferred.value = null;
    });

    try {
        const media = window.matchMedia('(display-mode: standalone)');
        media.addEventListener?.('change', (event) => {
            if (event.matches) {
                standalone.value = true;
                installed.value = true;
            }
        });
    } catch {
        // Navegador sin soporte para matchMedia events.
    }
}

const userAgent = (): string => (typeof navigator === 'undefined' ? '' : navigator.userAgent || '');

const detectPlatform = (ua: string): DevicePlatform => {
    if (/iPhone|iPad|iPod/i.test(ua) || (/Macintosh/i.test(ua) && typeof navigator !== 'undefined' && navigator.maxTouchPoints > 1)) {
        return 'ios';
    }
    if (/Android/i.test(ua)) return 'android';
    if (/Windows/i.test(ua)) return 'windows';
    if (/Macintosh|Mac OS X/i.test(ua)) return 'macos';
    return 'other';
};

const detectBrowser = (ua: string): DeviceBrowser => {
    if (/SamsungBrowser/i.test(ua)) return 'samsung';
    if (/Edg\//i.test(ua)) return 'edge';
    if (/Firefox|FxiOS/i.test(ua)) return 'firefox';
    if (/Chrome|CriOS/i.test(ua)) return 'chrome';
    if (/Safari/i.test(ua)) return 'safari';
    return 'other';
};

export function useInstallPrompt() {
    bind();

    const ua = computed(userAgent);
    const platform = computed<DevicePlatform>(() => detectPlatform(ua.value));
    const browser = computed<DeviceBrowser>(() => detectBrowser(ua.value));
    const isIOS = computed(() => platform.value === 'ios');
    const isAndroid = computed(() => platform.value === 'android');
    const isDesktop = computed(() => ['windows', 'macos'].includes(platform.value));
    const isStandalone = computed(() => standalone.value || installed.value);
    const canInstall = computed(() => deferred.value !== null && !isStandalone.value);
    const needsInstructions = computed(() => !isStandalone.value && !canInstall.value);
    const isSafariIOS = computed(() => isIOS.value && browser.value === 'safari');

    const instructions = computed(() => {
        if (isIOS.value) {
            return isSafariIOS.value
                ? 'Toca el botón Compartir y luego “Agregar a pantalla de inicio”.'
                : 'Abre esta página en Safari y toca Compartir → “Agregar a pantalla de inicio”.';
        }

        if (isAndroid.value) {
            return 'Abre el menú del navegador (⋮) y elige “Instalar app” o “Agregar a pantalla de inicio”.';
        }

        if (isDesktop.value) {
            return 'Usa el icono de instalación en la barra de direcciones o el menú del navegador → “Instalar app”.';
        }

        return 'Usa la opción “Instalar app” o “Agregar a pantalla de inicio” de tu navegador.';
    });

    const install = async (): Promise<boolean> => {
        if (!deferred.value) {
            return false;
        }

        await deferred.value.prompt();
        const choice = await deferred.value.userChoice;
        deferred.value = null;

        if (choice.outcome === 'accepted') {
            installed.value = true;
            standalone.value = true;
        }

        return choice.outcome === 'accepted';
    };

    return {
        canInstall,
        installed,
        isStandalone,
        needsInstructions,
        platform,
        browser,
        isIOS,
        isAndroid,
        isDesktop,
        isSafariIOS,
        instructions,
        install,
    };
}
