import { computed, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

export interface AssistantCarCard {
    kind: 'local' | 'external';
    id: string;
    slug: string;
    title: string;
    brand?: string | null;
    model?: string | null;
    version?: string | null;
    year?: number | null;
    price?: number | null;
    km?: number | null;
    location?: string | null;
    image?: string | null;
    gallery?: string[];
    body?: string | null;
    transmission?: string | null;
    fuel?: string | null;
    platformName: string;
    platformColor: string;
    platformInitials: string;
    url: string;
}

export interface AssistantFinancingOffer {
    nombre: string;
    tipo: string;
    elegible: boolean;
    mensualidad: number;
    tasa: number;
    cat: number;
    plazoEfectivo: number;
    probabilidadAprobacion: number;
    motivo?: string | null;
    politicasUrl?: string | null;
    politicasResumen?: string | null;
}

export interface AssistantFinancingSummary {
    vehicleLabel: string;
    price: number;
    downPayment: number;
    downPaymentPct: number;
    financedAmount: number;
    termMonths: number;
    serviceFee: number;
    estimatedMonthly: number;
    score: number;
    riskLevel: string;
    isEstimate: boolean;
    eligibleCount: number;
    totalFinancieras: number;
    creditUrl: string;
    topOffers: AssistantFinancingOffer[];
}

export interface AssistantMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    cars?: AssistantCarCard[];
    financing?: AssistantFinancingSummary | null;
    quickReplies?: string[];
    catalogUrl?: string | null;
    links?: { label: string; url: string }[];
    createdAt: number;
}

interface AssistantPageContext {
    path: string;
    car_slug?: string;
    car_kind?: 'local' | 'external';
    car_title?: string;
    car_price?: number;
    car_year?: number;
    car_brand?: string;
    car_model?: string;
}

interface AssistantSelectedCarContext {
    id?: string;
    slug: string;
    kind: 'local' | 'external';
    price?: number | null;
    year?: number | null;
    brand?: string | null;
    model?: string | null;
}

interface AssistantApiResponse {
    reply: string;
    cars?: AssistantCarCard[];
    financing?: AssistantFinancingSummary | null;
    quickReplies?: string[];
    catalogUrl?: string | null;
    links?: { label: string; url: string }[];
    source?: 'ai' | 'fallback';
}

const STORAGE_KEY = 'wecar:assistant-chat:v1';
const MAX_STORED_MESSAGES = 20;
const MAX_API_HISTORY = 12;

function getCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

function createMessageId(prefix: string): string {
    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

function readStoredMessages(): AssistantMessage[] {
    if (typeof window === 'undefined') {
        return [];
    }

    try {
        const raw = window.sessionStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return [];
        }

        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) {
            return [];
        }

        return parsed
            .filter(
                (item): item is AssistantMessage =>
                    item &&
                    typeof item === 'object' &&
                    (item.role === 'user' || item.role === 'assistant') &&
                    typeof item.content === 'string' &&
                    item.content.trim().length > 0,
            )
            .slice(-MAX_STORED_MESSAGES);
    } catch {
        return [];
    }
}

function persistMessages(list: AssistantMessage[]): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(list.slice(-MAX_STORED_MESSAGES)));
    } catch {
        // Ignorar errores de cuota de almacenamiento
    }
}

function messagePayloadContent(message: AssistantMessage): string {
    if (message.role === 'user') {
        return message.content;
    }

    const facts: string[] = [];

    if (message.cars && message.cars.length > 0) {
        facts.push(
            '[Datos verificados mostrados en esta respuesta: '
            + message.cars.slice(0, 6).map((car) => [
                car.title,
                car.year ? `año ${car.year}` : null,
                car.price && car.price > 0 ? `$${Math.round(car.price).toLocaleString('es-MX')} MXN` : 'precio no disponible',
                car.km !== null && car.km !== undefined ? `${Math.round(car.km).toLocaleString('es-MX')} km` : null,
                car.url,
            ].filter(Boolean).join(' · ')).join(' | ')
            + ']',
        );
    }

    if (message.financing) {
        facts.push(
            `[Datos de simulación: precio $${Math.round(message.financing.price).toLocaleString('es-MX')} MXN, `
            + `enganche ${message.financing.downPaymentPct}%, plazo ${message.financing.termMonths} meses, `
            + `mensualidad estimada $${Math.round(message.financing.estimatedMonthly).toLocaleString('es-MX')} MXN]`,
        );
    }

    return [message.content, ...facts].join('\n').slice(0, 600);
}

function normalizedPrompt(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
}

export function useAssistantChat() {
    const page = usePage<Record<string, unknown>>();
    const isOpen = ref(false);
    const messages = ref<AssistantMessage[]>([]);
    const loading = ref(false);
    const error = ref<string | null>(null);
    const hydrated = ref(false);

    onMounted(() => {
        messages.value = readStoredMessages();
        hydrated.value = true;
    });

    watch(
        messages,
        (next) => {
            if (hydrated.value) {
                persistMessages(next);
            }
        },
        { deep: true },
    );

    const pageContext = computed<AssistantPageContext>(() => {
        const rawUrl = typeof page.url === 'string' ? page.url : '/';
        const path = rawUrl.split('?')[0] || '/';
        const context: AssistantPageContext = { path };

        const carProp = page.props.car as Record<string, unknown> | undefined;
        if (carProp && typeof carProp === 'object' && typeof carProp.slug === 'string' && carProp.slug.length > 0) {
            const isExternal = Boolean(page.props.external) || path.startsWith('/auto-externo');
            context.car_slug = carProp.slug;
            context.car_kind = isExternal ? 'external' : 'local';

            if (typeof carProp.title === 'string' && carProp.title.length > 0) {
                context.car_title = carProp.title;
            }
            if (typeof carProp.price === 'number' && carProp.price > 0) {
                context.car_price = carProp.price;
            }
            if (typeof carProp.year === 'number' && carProp.year >= 1990) {
                context.car_year = carProp.year;
            }
            if (typeof carProp.brand === 'string' && carProp.brand.length > 0) {
                context.car_brand = carProp.brand;
            }
            if (typeof carProp.model === 'string' && carProp.model.length > 0) {
                context.car_model = carProp.model;
            }
        }

        return context;
    });

    const initialQuickReplies = computed<string[]>(() => {
        if (pageContext.value.car_slug) {
            return [
                'Cotizar crédito para este auto',
                '¿Qué enganche mínimo piden para este año?',
                'Buscar autos similares más económicos',
                '¿Qué debo revisar de este auto?',
            ];
        }

        if (pageContext.value.path.startsWith('/credito')) {
            return [
                'Simular crédito de $320,000 con 20% de enganche',
                '¿Qué financieras aceptan autos 2018?',
                '¿Qué requisitos piden los bancos?',
            ];
        }

        return [
            '¿Qué servicios ofrece WeCar?',
            '¿Cómo funciona comprar un auto?',
            '¿Cómo puedo vender mi auto?',
            '¿Qué debo revisar al comprar un auto usado?',
            'Busco SUV automática hasta $400,000',
        ];
    });

    function open(): void {
        isOpen.value = true;
    }

    function close(): void {
        isOpen.value = false;
    }

    function toggle(): void {
        isOpen.value = !isOpen.value;
    }

    function resetConversation(): void {
        messages.value = [];
        error.value = null;

        if (typeof window !== 'undefined') {
            try {
                window.sessionStorage.removeItem(STORAGE_KEY);
            } catch {
                // noop
            }
        }
    }

    async function sendMessage(
        rawText: string,
        options: { selectedCar?: AssistantSelectedCarContext } = {},
    ): Promise<void> {
        const text = rawText.trim().slice(0, 600);
        if (!text || loading.value) {
            return;
        }

        error.value = null;
        if (!isOpen.value) {
            isOpen.value = true;
        }

        const userMsg: AssistantMessage = {
            id: createMessageId('u'),
            role: 'user',
            content: text,
            createdAt: Date.now(),
        };

        messages.value = [...messages.value, userMsg].slice(-MAX_STORED_MESSAGES);
        loading.value = true;

        try {
            const payloadMessages = messages.value.slice(-MAX_API_HISTORY).map((item) => ({
                role: item.role,
                content: messagePayloadContent(item),
            }));

            const response = await fetch('/api/assistant/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    messages: payloadMessages,
                    context: {
                        ...pageContext.value,
                        ...(options.selectedCar ? { selected_car: options.selectedCar } : {}),
                    },
                }),
            });

            if (response.status === 429) {
                throw new Error('Has enviado varios mensajes muy rápido. Espera unos segundos e intenta de nuevo.');
            }

            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw new Error(
                    typeof body?.message === 'string' && body.message.length > 0
                        ? body.message
                        : 'No pude procesar tu mensaje en este momento. Intenta de nuevo.',
                );
            }

            const data = (await response.json()) as AssistantApiResponse;

            const assistantMsg: AssistantMessage = {
                id: createMessageId('a'),
                role: 'assistant',
                content: data.reply || 'Aquí tienes la información solicitada.',
                cars: Array.isArray(data.cars) ? data.cars : [],
                financing: data.financing ?? null,
                quickReplies: Array.isArray(data.quickReplies) ? data.quickReplies : [],
                catalogUrl: typeof data.catalogUrl === 'string' ? data.catalogUrl : null,
                links: Array.isArray(data.links) ? data.links : [],
                createdAt: Date.now(),
            };

            messages.value = [...messages.value, assistantMsg].slice(-MAX_STORED_MESSAGES);
        } catch (err) {
            error.value = err instanceof Error ? err.message : 'Ocurrió un error al conectar con WeCar IA.';
        } finally {
            loading.value = false;
        }
    }

    async function sendQuickReply(prompt: string): Promise<void> {
        const normalized = normalizedPrompt(prompt);
        const isFinancePrompt = /\b(cotiza|cotizar|credito|financiar|financiamiento)\b/.test(normalized);

        if (!isFinancePrompt) {
            await sendMessage(prompt);

            return;
        }

        const assistantCars = messages.value
            .slice()
            .reverse()
            .flatMap((message) => message.role === 'assistant' ? (message.cars ?? []) : []);
        const normalizedPromptText = normalizedPrompt(prompt);
        const selectedCar = assistantCars.find((car) => {
            const title = normalizedPrompt(car.title);

            return title !== '' && normalizedPromptText.includes(title);
        }) ?? assistantCars[0];

        if (selectedCar) {
            await sendMessage(prompt, {
                selectedCar: {
                    id: selectedCar.id,
                    slug: selectedCar.slug,
                    kind: selectedCar.kind,
                    price: selectedCar.price,
                    year: selectedCar.year,
                    brand: selectedCar.brand,
                    model: selectedCar.model,
                },
            });

            return;
        }

        if (normalizedPromptText.includes('este auto') && pageContext.value.car_slug) {
            await sendMessage(prompt, {
                selectedCar: {
                    slug: pageContext.value.car_slug,
                    kind: pageContext.value.car_kind ?? 'local',
                    price: pageContext.value.car_price,
                    year: pageContext.value.car_year,
                    brand: pageContext.value.car_brand,
                    model: pageContext.value.car_model,
                },
            });

            return;
        }

        await sendMessage(prompt);
    }

    async function askToFinanceCar(car: AssistantCarCard): Promise<void> {
        const parts = [`Cotiza el crédito para ${car.title}`];
        if (car.price && car.price > 0) {
            parts.push(`de $${Math.round(car.price).toLocaleString('es-MX')} MXN`);
        }
        if (car.year) {
            parts.push(`año ${car.year}`);
        }
        parts.push('con 20% de enganche a 48 meses');

        await sendMessage(parts.join(' '), {
            selectedCar: {
                id: car.id,
                slug: car.slug,
                kind: car.kind,
                price: car.price,
                year: car.year,
                brand: car.brand,
                model: car.model,
            },
        });
    }

    return {
        isOpen,
        messages,
        loading,
        error,
        pageContext,
        initialQuickReplies,
        open,
        close,
        toggle,
        resetConversation,
        sendMessage,
        sendQuickReply,
        askToFinanceCar,
    };
}
