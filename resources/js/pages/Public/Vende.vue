<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    AlertCircle,
    BadgeDollarSign,
    Building2,
    Camera,
    Car as CarIcon,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    CircleDollarSign,
    ClipboardCheck,
    Crown,
    FileCheck2,
    HelpCircle,
    ImagePlus,
    Info,
    LoaderCircle,
    MapPin,
    RefreshCw,
    ShieldCheck,
    Sparkles,
    Star,
    Trash2,
    Upload,
    X,
    Zap,
} from '@lucide/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import FormErrorSummary from '@/components/ui/FormErrorSummary.vue';
import MoneyInput from '@/components/ui/MoneyInput.vue';
import PhoneInput from '@/components/ui/PhoneInput.vue';
import { paymentMethodIcon, type PaymentMethodKey, type PaymentMethodOption } from '@/lib/paymentMethods';
import {
    bodyTypes,
    exteriorColors,
    fuelTypes,
    insuranceOptions,
    interiorColors,
    invoiceTypes,
    transmissions,
    vehicleYears,
    withLegacyOption,
} from '@/lib/carCatalog';
import { formatMxn, parseAmount } from '@/lib/currency';
import {
    clearVendeDraft,
    readVendeDraft,
    readVendeDraftImages,
    saveVendeDraftImages,
    writeVendeDraft,
} from '@/composables/useVendeDraft';
import type { MarketPrice, PriceComparables } from '@/types/pricing';

const props = defineProps<{
    brands: { id: string; name: string; slug: string; models: { id: string; name: string }[] }[];
    plans: { id: string; key_name: string; name: string; price: number; max_cars: number; highlight: boolean; duration?: string }[];
    filters: { bodies: string[]; transmissions: string[]; fuels: string[]; colors: string[] };
    seo: { title: string; description: string; canonical: string };
    activePlan?: { name: string | null; key: string | null; ends_at: string | null; max_cars: number; used_cars: number } | null;
    agencyPlan?: { name: string; ends_at: string | null; max_cars: number; used_cars: number; active: boolean } | null;
    adminMode?: boolean;
    editMode?: boolean;
    defaultWhatsapp?: string | null;
    car?: {
        id: string;
        brand_id: string | null;
        model_id: string | null;
        version_id: string | null;
        version_name: string | null;
        year: number;
        km: number;
        price: number;
        description: string | null;
        transmission: string | null;
        fuel: string | null;
        body: string | null;
        color: string | null;
        interior_color: string | null;
        invoice_type: string | null;
        owners_count: number | null;
        insurance_status: string | null;
        city: string | null;
        state: string | null;
        contact_whatsapp: string | null;
        accepts_trade: boolean;
        trade_preference: string | null;
        vin: string | null;
        serial_number: string | null;
        plates: string | null;
        gallery: string[];
        image: string | null;
    } | null;
}>();

const page = usePage<{
    auth: { user: { id: string; name: string; email: string; roles: string[] } | null };
    currentAgency: { name: string; slug: string } | null;
    paymentMethodOptions?: PaymentMethodOption[];
}>();

const step = ref(1);
const isAdmin = computed(() => {
    const roles = page.props.auth.user?.roles ?? [];
    return roles.includes('superadmin') || roles.includes('manager');
});
const steps = [
    { n: 1, label: 'Datos', icon: CarIcon },
    { n: 2, label: 'Precio', icon: CircleDollarSign },
    { n: 3, label: 'Imágenes', icon: Camera },
    { n: 4, label: 'Publica', icon: ClipboardCheck },
];

const defaultPlanKey = computed(
    () => props.activePlan?.key || props.plans.find((p) => p.price === 0)?.key_name || props.plans[0]?.key_name || 'basico',
);

const initialFormValues = () => ({
    brand_id: props.car?.brand_id ?? '',
    model_id: props.car?.model_id ?? '',
    version_id: props.car?.version_id ?? '',
    year: props.car?.year ?? new Date().getFullYear() - 2,
    km: props.car?.km ?? 45000,
    price: props.car?.price ?? (null as number | null),
    price_confirmed: false,
    description: props.car?.description ?? '',
    transmission: props.car?.transmission ?? 'Automática',
    fuel: props.car?.fuel ?? 'Gasolina',
    body: props.car?.body ?? 'Sedán',
    color: props.car?.color ?? 'Blanco',
    interior_color: props.car?.interior_color ?? '',
    invoice_type: props.car?.invoice_type ?? '',
    owners_count: props.car?.owners_count ?? '',
    insurance_status: props.car?.insurance_status ?? '',
    city: props.car?.city ?? 'Monterrey, NL',
    state: props.car?.state ?? 'Nuevo León',
    contact_whatsapp: props.car?.contact_whatsapp ?? props.defaultWhatsapp ?? '',
    accepts_trade: props.car?.accepts_trade ?? false,
    trade_preference: props.car?.trade_preference ?? '',
    vin: props.car?.vin ?? '',
    serial_number: props.car?.serial_number ?? '',
    plates: props.car?.plates ?? '',
    plan_key: defaultPlanKey.value,
    payment_method: '' as PaymentMethodKey | '',
    images: [] as File[],
});

const form = useForm(initialFormValues());

const draftUserId = computed(() => page.props.auth.user?.id ?? null);
const draftEnabled = computed(() => !props.editMode && !props.adminMode && Boolean(page.props.auth.user));
const draftReady = ref(false);
const restoringDraft = ref(false);
const draftSavedAt = ref<number | null>(null);
const draftRestored = ref(false);

const draftSavedLabel = computed(() => {
    if (!draftSavedAt.value) return '';

    return new Date(draftSavedAt.value).toLocaleTimeString('es-MX', {
        hour: '2-digit',
        minute: '2-digit',
    });
});

const draftSnapshot = () => {
    const { images: _images, payment_method: _paymentMethod, ...rest } = form.data();
    return rest;
};

const flushDraftNow = () => {
    if (!draftReady.value || restoringDraft.value || !draftEnabled.value) return;
    const savedAt = writeVendeDraft(draftUserId.value, draftSnapshot(), step.value, primaryImage.value);
    if (savedAt) {
        draftSavedAt.value = savedAt;
    }
};

const clearDraft = () => {
    draftSavedAt.value = null;
    draftRestored.value = false;
    void clearVendeDraft(draftUserId.value);
};

const discardDraft = async () => {
    if (draftTimer) clearTimeout(draftTimer);
    restoringDraft.value = true;
    await clearVendeDraft(draftUserId.value);
    form.defaults(initialFormValues());
    form.reset();
    form.clearErrors();
    stepErrors.value = {};
    versions.value = [];
    primaryImage.value = '';
    step.value = 1;
    draftSavedAt.value = null;
    draftRestored.value = false;
    await nextTick();
    restoringDraft.value = false;
    toast.success('Borrador descartado.');
};

let draftTimer: ReturnType<typeof setTimeout> | null = null;

const persistDraft = () => {
    if (!draftReady.value || restoringDraft.value || !draftEnabled.value) return;

    if (draftTimer) clearTimeout(draftTimer);

    draftTimer = setTimeout(() => {
        flushDraftNow();
    }, 400);
};

watch(() => [form.data(), step.value, primaryImage.value], persistDraft, { deep: true });

watch(
    () => form.images,
    (files) => {
        if (!draftReady.value || restoringDraft.value || !draftEnabled.value) return;
        void saveVendeDraftImages(draftUserId.value, files);
        persistDraft();
    },
);

const existingImages = ref<string[]>(
    props.car
        ? [...new Set([...(props.car.gallery ?? []), props.car.image].filter((image): image is string => Boolean(image)))]
        : [],
);
const removedExistingImages = ref<string[]>([]);
const primaryImage = ref<string>(props.car?.image ?? existingImages.value[0] ?? '');

let removeHttpExceptionListener: (() => void) | null = null;

onMounted(async () => {
    window.addEventListener('beforeunload', flushDraftNow);
    window.addEventListener('pagehide', flushDraftNow);

    removeHttpExceptionListener = router.on('httpException', (event) => {
        if (event.detail.response?.status === 413) {
            event.preventDefault();
            stepErrors.value.images =
                'Las imágenes superan el tamaño máximo permitido por el servidor. Intenta subir menos fotos o de menor tamaño.';
            step.value = 3;
            toast.error('Las imágenes son demasiado pesadas (error 413). Reduce la cantidad o peso de las fotos.');
        }
    });

    if (!draftEnabled.value) {
        draftReady.value = true;
        return;
    }

    restoringDraft.value = true;

    try {
        const draft = readVendeDraft(draftUserId.value);
        const savedImages = await readVendeDraftImages(draftUserId.value);

        if (draft) {
            const restoredVersionId = typeof draft.data.version_id === 'string' ? draft.data.version_id : '';
            const availablePlanKeys = new Set(props.plans.map((plan) => plan.key_name));

            for (const key of Object.keys(draft.data)) {
                if (key === 'images' || key === 'payment_method' || !(key in form)) {
                    continue;
                }

                if (key === 'plan_key') {
                    const candidatePlan = String(draft.data.plan_key ?? '');
                    if (!props.activePlan && availablePlanKeys.has(candidatePlan)) {
                        form.plan_key = candidatePlan;
                    }
                    continue;
                }

                (form as unknown as Record<string, unknown>)[key] = draft.data[key];
            }

            if (savedImages.length > 0) {
                form.images = savedImages.slice(0, 12);
                primaryImage.value = draft.primaryImage || 'new:0';
            }

            if (form.model_id && form.year) {
                await loadVersions(false, restoredVersionId);
            }

            const maxSafeStep = form.images.length > 0 ? 4 : 3;
            step.value = Math.max(1, Math.min(draft.step || 1, maxSafeStep));
            draftSavedAt.value = draft.updatedAt;
            draftRestored.value = true;
        }
    } catch {
        clearDraft();
    } finally {
        await nextTick();
        restoringDraft.value = false;
        draftReady.value = true;
    }
});

const acceptsTrade = computed({
    get: () => (form.accepts_trade ? '1' : '0'),
    set: (value: string) => {
        form.accepts_trade = value === '1';
    },
});

const exteriorColorOptions = computed(() =>
    withLegacyOption(props.filters.colors.length ? props.filters.colors : exteriorColors, form.color),
);
const interiorColorOptions = computed(() => withLegacyOption(interiorColors, form.interior_color));
const invoiceOptions = computed(() => withLegacyOption(invoiceTypes, form.invoice_type));
const insuranceOptionsList = computed(() => withLegacyOption(insuranceOptions, form.insurance_status));
const bodyOptions = computed(() =>
    props.filters.bodies.length ? props.filters.bodies : bodyTypes,
);
const transmissionOptions = computed(() =>
    props.filters.transmissions.length ? props.filters.transmissions : transmissions,
);
const fuelOptions = computed(() => (props.filters.fuels.length ? props.filters.fuels : fuelTypes));

const invoiceLabel = (value: string) =>
    value === 'Factura original' ? 'Factura original (registro anterior)' : value;
const insuranceLabel = (value: string) =>
    ({ Vigente: 'Con seguro (registro anterior)', Vencido: 'Sin seguro (registro anterior)' })[value] ?? value;
const ownerOptions = Array.from({ length: 8 }, (_, index) => index + 1);


const fieldClass =
    'mt-1.5 h-[52px] w-full rounded-full border border-input bg-[#FAF9F7] px-4 text-sm font-medium text-secondary outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20 disabled:cursor-not-allowed disabled:opacity-50';

const models = computed(() => props.brands.find((brand) => brand.id === form.brand_id)?.models ?? []);
const selectedBrand = computed(() => props.brands.find((brand) => brand.id === form.brand_id) ?? null);
const selectedModel = computed(() => selectedBrand.value?.models.find((model) => model.id === form.model_id) ?? null);
const versions = ref<{ id: string; name: string }[]>(
    props.car?.version_id ? [{ id: props.car.version_id, name: props.car.version_name ?? 'Versión actual' }] : [],
);
const selectedVersion = computed(() => versions.value.find((version) => version.id === form.version_id) ?? null);
const previewTitle = computed(
    () =>
        [form.year, selectedBrand.value?.name, selectedModel.value?.name, selectedVersion.value?.name]
            .filter(Boolean)
            .join(' ') || 'Tu auto',
);
const previewVerified = computed(
    () => Boolean(form.vin && form.serial_number && form.plates && /^[A-Za-z0-9]{17}$/.test(form.vin)),
);
const versionsLoading = ref(false);
const versionsError = ref('');
let versionsTimer: ReturnType<typeof setTimeout> | null = null;
const selectedPlan = computed(() => props.plans.find((plan) => plan.key_name === form.plan_key) ?? null);
const coveredPlan = computed(() => Boolean(props.activePlan || props.agencyPlan));
const paymentOptions = computed<PaymentMethodOption[]>(() => page.props.paymentMethodOptions ?? []);

const finalPlanPrice = computed(() => {
    if (props.adminMode || isAdmin.value || coveredPlan.value) return 0;
    if (!selectedPlan.value) return 0;
    return selectedPlan.value.price;
});

const requiresMethodSelection = computed(
    () => !props.adminMode && !isAdmin.value && !coveredPlan.value && finalPlanPrice.value > 0,
);

const selectedPaymentOption = computed(
    () => paymentOptions.value.find((option) => option.key === form.payment_method) ?? null,
);

watch(
    paymentOptions,
    (options) => {
        if (!options.some((option) => option.key === form.payment_method)) {
            form.payment_method = options[0]?.key ?? '';
        }
    },
    { immediate: true },
);

const priceComparables = ref<PriceComparables | null>(null);
const priceMarket = ref<MarketPrice | null>(null);
const comparablesLoading = ref(false);
const marketLoading = ref(false);
const comparablesError = ref('');
const marketError = ref('');
const marketRequested = ref(false);
let comparablesController: AbortController | null = null;
let marketController: AbortController | null = null;
let priceTimer: ReturnType<typeof setTimeout> | null = null;
let comparablesSequence = 0;
let marketSequence = 0;

const shouldShowMarket = computed(
    () => marketRequested.value || (step.value === 2 && Boolean(form.model_id && form.version_id && form.year)),
);

const resetPriceSuggestions = () => {
    comparablesController?.abort();
    marketController?.abort();
    comparablesLoading.value = false;
    marketLoading.value = false;
    comparablesError.value = '';
    marketError.value = '';
    marketRequested.value = false;
    priceComparables.value = null;
    priceMarket.value = null;
};

const loadMarketPrice = async (refresh = false) => {
    if (!form.model_id || !form.version_id || !form.year) return;

    const sequence = ++marketSequence;
    marketRequested.value = true;
    marketController?.abort();
    marketController = new AbortController();
    marketLoading.value = true;
    marketError.value = '';
    if (refresh) {
        priceMarket.value = null;
    }

    try {
        const params = new URLSearchParams({
            model_id: form.model_id,
            version_id: form.version_id,
            year: String(form.year),
            km: String(form.km || 0),
        });
        if (refresh) {
            params.set('refresh', '1');
        }
        const response = await fetch(`/api/car-price-suggestions/market?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: marketController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(payload.message || payload.error || 'No pudimos consultar el Libro Azul ni el mercado.');
        }

        if (sequence === marketSequence) {
            priceMarket.value = payload;
            marketError.value = payload.error ?? '';
        }
    } catch (error) {
        if ((error as Error)?.name !== 'AbortError' && sequence === marketSequence) {
            marketError.value = error instanceof Error ? error.message : 'No pudimos consultar el Libro Azul ni el mercado.';
        }
    } finally {
        if (sequence === marketSequence) marketLoading.value = false;
    }
};

const loadPriceSuggestions = async () => {
    if (step.value !== 2 || !form.model_id || !form.version_id || !form.year) {
        resetPriceSuggestions();
        return;
    }

    const sequence = ++comparablesSequence;
    comparablesController?.abort();
    comparablesController = new AbortController();
    comparablesLoading.value = true;
    comparablesError.value = '';
    priceComparables.value = null;
    priceMarket.value = null;
    marketError.value = '';

    void loadMarketPrice();

    try {
        const params = new URLSearchParams({
            model_id: form.model_id,
            version_id: form.version_id,
            year: String(form.year),
            km: String(form.km || 0),
        });
        const response = await fetch(`/api/car-price-suggestions/comparables?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: comparablesController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(payload.message || payload.error || 'No pudimos calcular los comparables.');
        }

        if (sequence !== comparablesSequence) return;

        priceComparables.value = payload;
    } catch (error) {
        if ((error as Error)?.name !== 'AbortError' && sequence === comparablesSequence) {
            comparablesError.value = error instanceof Error ? error.message : 'No pudimos calcular los comparables.';
        }
    } finally {
        if (sequence === comparablesSequence) comparablesLoading.value = false;
    }
};

watch(
    () => [step.value, form.model_id, form.version_id, form.year, form.km],
    () => {
        if (priceTimer) clearTimeout(priceTimer);
        resetPriceSuggestions();

        if (step.value !== 2) return;
        priceTimer = setTimeout(loadPriceSuggestions, 600);
    },
);

onBeforeUnmount(() => {
    flushDraftNow();
    window.removeEventListener('beforeunload', flushDraftNow);
    window.removeEventListener('pagehide', flushDraftNow);
    removeHttpExceptionListener?.();
    if (draftTimer) clearTimeout(draftTimer);
    if (priceTimer) clearTimeout(priceTimer);
    if (versionsTimer) clearTimeout(versionsTimer);
    previewUrls.value.forEach((url) => URL.revokeObjectURL(url));
    resetPriceSuggestions();
});

const stepErrors = ref<Record<string, string>>({});

const errorFor = (field: string): string =>
    stepErrors.value[field] ?? (form.errors as Record<string, string>)[field] ?? '';

const hasError = (field: string): boolean => Boolean(errorFor(field));

const validateStep = (target: number): boolean => {
    const errors: Record<string, string> = {};

    if (target === 1) {
        if (!form.year) errors.year = 'Selecciona el año del auto.';
        if (!form.brand_id) errors.brand_id = 'Selecciona la marca.';
        if (!form.model_id) errors.model_id = 'Selecciona el modelo.';
        if (!form.version_id) errors.version_id = 'Selecciona la versión.';
        if (!Number.isFinite(Number(form.km)) || Number(form.km) < 0) {
            errors.km = 'Ingresa un kilometraje válido.';
        }
        if (form.description.trim().length < 20) {
            errors.description = 'La descripción debe tener al menos 20 caracteres.';
        }
    }

    if (target === 2) {
        const price = parseAmount(form.price as number | null);
        if (price === null) {
            errors.price = 'Ingresa el precio del auto.';
        } else if (price < 1000) {
            errors.price = 'El precio debe ser de al menos $1,000 MXN.';
        }
        if (!form.city.trim()) errors.city = 'Ingresa la ciudad donde está el auto.';
        if (!/^\d{10,15}$/.test(form.contact_whatsapp.replace(/\D/g, ''))) {
            errors.contact_whatsapp = 'Ingresa un WhatsApp válido de 10 a 15 dígitos.';
        }
    }

    if (target === 3 && existingImages.value.length + form.images.length === 0) {
        errors.images = 'Sube al menos una fotografía del auto.';
    }

    stepErrors.value = errors;

    const firstField = Object.keys(errors)[0];

    if (firstField) {
        void nextTick(() => {
            const element = document.querySelector<HTMLElement>(`[data-field="${firstField}"]`);
            element?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            element?.focus({ preventScroll: true });
        });

        return false;
    }

    return true;
};

const nextStep = () => {
    if (validateStep(step.value)) {
        step.value += 1;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const fieldStateClass = (field: string): string =>
    hasError(field) ? `${fieldClass} border-destructive ring-2 ring-destructive/20` : fieldClass;

const fieldLabels: Record<string, string> = {
    year: 'año', brand_id: 'marca', model_id: 'modelo', version_id: 'versión', km: 'kilometraje',
    description: 'descripción', price: 'precio', city: 'ciudad', images: 'fotografías',
};

const missingSummary = computed(() =>
    Object.keys({ ...stepErrors.value, ...(form.errors as Record<string, string>) })
        .map((field) => fieldLabels[field] ?? field)
        .filter(Boolean),
);

watch(
    () => form.errors,
    (errors) => {
        const firstField = Object.keys(errors)[0];

        if (!firstField) return;

        stepErrors.value = {};
        void nextTick(() => {
            const element = document.querySelector<HTMLElement>(`[data-field="${firstField}"]`);
            element?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            element?.focus({ preventScroll: true });
        });
    },
    { deep: true },
);

const loadVersions = async (force = false, preferredVersionId?: string) => {
    if (!form.model_id || !form.year) {
        versions.value = [];
        form.version_id = '';
        return;
    }

    versionsLoading.value = true;
    versionsError.value = '';

    try {
        const params = new URLSearchParams({
            model_id: form.model_id,
            brand_id: form.brand_id,
            year: String(form.year),
        });
        if (force) {
            params.set('refresh', '1');
        }
        const response = await fetch(`/api/car-versions?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new Error(payload.error || 'No pudimos cargar las versiones.');
        }

        versions.value = payload.versions ?? [];

        const currentVersion = props.car?.version_id
            ? { id: props.car.version_id, name: props.car.version_name ?? 'Versión actual' }
            : null;

        if (currentVersion && !versions.value.some((version) => version.id === currentVersion.id)) {
            versions.value = [currentVersion, ...versions.value];
        }

        const desiredVersionId = preferredVersionId ?? form.version_id;

        if (desiredVersionId && versions.value.some((version) => version.id === desiredVersionId)) {
            form.version_id = desiredVersionId;
        } else if (form.version_id && !versions.value.some((version) => version.id === form.version_id)) {
            form.version_id = '';
        }
    } catch (error) {
        versions.value = [];
        form.version_id = '';
        versionsError.value = error instanceof Error ? error.message : 'No pudimos cargar las versiones.';
    } finally {
        versionsLoading.value = false;
    }
};

watch(
    () => [form.brand_id, form.model_id, form.year],
    () => {
        if (restoringDraft.value) return;

        versions.value = [];
        form.version_id = '';
        versionsError.value = '';

        if (versionsTimer) clearTimeout(versionsTimer);
        versionsTimer = setTimeout(() => void loadVersions(), 600);
    },
);

const loadImageElement = (file: File): Promise<{ width: number; height: number; draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void; cleanup: () => void } | null> => {
    if (typeof createImageBitmap === 'function') {
        return createImageBitmap(file)
            .then((bitmap) => ({
                width: bitmap.width,
                height: bitmap.height,
                draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => ctx.drawImage(bitmap, 0, 0, w, h),
                cleanup: () => bitmap.close?.(),
            }))
            .catch(() => loadViaHtmlImage(file));
    }

    return loadViaHtmlImage(file);
};

const loadViaHtmlImage = (file: File): Promise<{ width: number; height: number; draw: (ctx: CanvasRenderingContext2D, w: number, h: number) => void; cleanup: () => void } | null> =>
    new Promise((resolve) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            resolve({
                width: img.naturalWidth || img.width,
                height: img.naturalHeight || img.height,
                draw: (ctx, w, h) => ctx.drawImage(img, 0, 0, w, h),
                cleanup: () => URL.revokeObjectURL(objectUrl),
            });
        };
        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(null);
        };
        img.src = objectUrl;
    });

const compressImage = async (file: File): Promise<File> => {
    if (!file.type.startsWith('image/') || file.type === 'image/gif') return file;

    const source = await loadImageElement(file);
    if (!source) return file;

    try {
        const maxSide = 1600;
        const scale = Math.min(1, maxSide / Math.max(source.width, source.height));

        if (scale === 1 && file.size <= 600 * 1024) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(source.width * scale));
        canvas.height = Math.max(1, Math.round(source.height * scale));
        const context = canvas.getContext('2d');

        if (!context) return file;

        source.draw(context, canvas.width, canvas.height);

        const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));

        if (!blob || blob.size >= file.size) return file;

        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    } catch {
        return file;
    } finally {
        source.cleanup();
    }
};

const totalUploadBytes = computed(() => form.images.reduce((sum, file) => sum + file.size, 0));
const totalUploadMb = computed(() => (totalUploadBytes.value / (1024 * 1024)).toFixed(1));
const compressingImages = ref(false);

const onFiles = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    if (!input.files) return;
    const availableSlots = Math.max(12 - existingImages.value.length - form.images.length, 0);
    if (availableSlots === 0) {
        input.value = '';
        toast.info('Ya alcanzaste el límite de 12 fotografías.');
        return;
    }
    const selected = Array.from(input.files).slice(0, availableSlots);
    input.value = '';
    stepErrors.value.images = '';
    compressingImages.value = true;
    try {
        const compressed = await Promise.all(selected.map((file) => compressImage(file)));
        const valid = compressed.filter((file) => {
            if (file.size > 8 * 1024 * 1024) {
                toast.error(`La imagen "${file.name}" supera el límite de 8 MB incluso tras optimizarla.`);
                return false;
            }
            return true;
        });
        form.images = [...form.images, ...valid].slice(0, Math.max(12 - existingImages.value.length, 0));
        if (!primaryImage.value && form.images.length > 0) {
            primaryImage.value = 'new:0';
        }
    } finally {
        compressingImages.value = false;
    }
};

const removeImage = (index: number) => {
    form.images = form.images.filter((_, i) => i !== index);

    if (primaryImage.value === `new:${index}`) {
        primaryImage.value = existingImages.value[0] ?? (form.images.length ? 'new:0' : '');
    }
};

const removeExistingImage = (image: string) => {
    existingImages.value = existingImages.value.filter((current) => current !== image);
    removedExistingImages.value.push(image);

    if (primaryImage.value === image) {
        primaryImage.value = existingImages.value[0] ?? (form.images.length ? 'new:0' : '');
    }
};

const setPrimaryImage = (value: string) => {
    primaryImage.value = value;
};

const previewUrls = ref<string[]>([]);

watch(
    () => form.images,
    (files) => {
        previewUrls.value.forEach((url) => URL.revokeObjectURL(url));
        previewUrls.value = files.map((file) => URL.createObjectURL(file));
    },
    { immediate: true },
);

const previewImage = computed(() => {
    if (primaryImage.value.startsWith('new:')) {
        return previewUrls.value[Number(primaryImage.value.replace('new:', ''))] ?? previewUrls.value[0] ?? '';
    }

    return primaryImage.value || existingImages.value[0] || previewUrls.value[0] || '';
});

const formatPrice = (val: number) => formatMxn(val);

const confidenceLabel = (value?: string) =>
    ({ high: 'alta', medium: 'media', low: 'baja', none: 'sin datos' })[value ?? 'none'] ?? 'baja';

const submit = () => {
    if (requiresMethodSelection.value && !form.payment_method) {
        form.setError('payment_method', 'Selecciona un método de pago disponible para continuar.');
        return;
    }

    form.transform((data) => ({
        ...data,
        payment_method: requiresMethodSelection.value ? data.payment_method : '',
        existing_images: existingImages.value,
        removed_images: removedExistingImages.value,
        primary_image: primaryImage.value,
    }));

    if (props.editMode && props.car) {
        form.patch(`/panel/publicaciones/${props.car.id}`, { forceFormData: true, preserveScroll: true });

        return;
    }

    form.post(props.adminMode ? '/admin/autos' : '/vende', {
        forceFormData: true,
        onSuccess: () => clearDraft(),
    });
};

const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();

        return;
    }

    window.location.href = props.adminMode ? '/admin/autos' : '/panel/publicaciones';
};
</script>

<template>
    <component :is="adminMode ? AdminLayout : PublicLayout">
        <SeoHead v-if="!adminMode" :title="seo.title" :description="seo.description" :canonical="seo.canonical" />

        <div :class="adminMode ? 'theme-public rounded-[28px] bg-background p-4 text-foreground sm:p-6 lg:p-8' : ''">
            <div v-if="adminMode" class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-secondary sm:text-3xl">Publicar auto</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Mismo flujo de publicación del panel de usuarios, sin cargo administrativo.</p>
                </div>
                <Link href="/admin/autos" class="rounded-full border border-border px-4 py-2 text-xs font-bold text-secondary transition hover:border-primary/40 hover:text-primary">
                    Volver a autos
                </Link>
            </div>

            <div v-if="editMode" class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-secondary sm:text-3xl">Editar publicación</h1>
                    <p class="mt-1 text-sm text-muted-foreground">Actualiza los datos y fotografías de tu anuncio.</p>
                </div>
                <Link href="/panel/publicaciones" class="rounded-full border border-border px-4 py-2 text-xs font-bold text-secondary transition hover:border-primary/40 hover:text-primary">
                    Volver a publicaciones
                </Link>
            </div>

            <section v-if="!adminMode" class="bg-background px-4 pt-12 pb-8 text-center sm:px-6 sm:pt-16">
                <div class="mx-auto max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-primary sm:text-sm">
                        Publica tu auto en menos de 2 minutos
                    </p>
                    <h1 class="mt-3 text-3xl font-black text-secondary sm:text-4xl">Vende en 4 simples pasos</h1>
                    <p class="mt-2 text-sm text-muted-foreground sm:text-base">
                        Llena los datos, sube fotos y elige tu plan.
                    </p>
                </div>
            </section>

        <!-- Requiere autenticación -->
        <section v-if="!page.props.auth.user" class="mx-auto max-w-lg px-4 py-20 text-center sm:px-6">
            <div class="rounded-3xl border border-border bg-card p-8 shadow-soft">
                <div class="grid h-16 w-16 place-items-center rounded-2xl bg-primary/10 text-primary mx-auto">
                    <CarIcon class="h-8 w-8" />
                </div>
                <h2 class="mt-6 text-2xl font-black text-secondary">Inicia sesión para publicar</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    Para garantizar la seguridad de compradores y vendedores, necesitas una cuenta activa en WeCar.
                </p>
                <div class="mt-8 flex flex-col sm:flex-row justify-center gap-3">
                    <Button as="a" href="/login?redirect=/vende" variant="outline" size="lg" class="w-full sm:w-auto">
                        Iniciar sesión
                    </Button>
                    <Button as="a" href="/registro?redirect=/vende" variant="hero" size="lg" class="w-full sm:w-auto shadow-elegant">
                        Crear cuenta gratis
                    </Button>
                </div>
            </div>
        </section>

        <!-- Wizard Form -->
        <section v-else class="mx-auto px-4 py-10 sm:px-6" :class="step === 4 ? 'max-w-6xl' : 'max-w-4xl'">
            <!-- Indicador de agencia si aplica -->
            <div v-if="page.props.currentAgency" class="mb-6 flex items-center gap-3 rounded-2xl border border-primary/40 bg-accent/50 p-4 text-sm text-secondary">
                <Building2 class="h-5 w-5 text-primary shrink-0" />
                <p>
                    Publicando como agencia: <strong>{{ page.props.currentAgency.name }}</strong>. El auto se registrará directamente en tu inventario.
                </p>
            </div>

            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3.5 py-2 text-xs font-semibold text-muted-foreground transition hover:border-primary/40 hover:text-primary"
                    @click="goBack"
                >
                    <ChevronLeft class="h-3.5 w-3.5" /> Volver atrás
                </button>

                <div
                    v-if="draftEnabled && draftSavedAt"
                    class="inline-flex items-center gap-2 rounded-full border border-border bg-card px-3 py-1.5 text-[11px] font-medium text-muted-foreground"
                >
                    <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600" />
                    <span>
                        {{ draftRestored ? 'Borrador restaurado' : 'Borrador guardado' }} · {{ draftSavedLabel }}
                    </span>
                    <button
                        type="button"
                        class="ml-1 font-bold text-destructive hover:underline"
                        @click="discardDraft"
                    >
                        Descartar
                    </button>
                </div>
            </div>

        <!-- Barra de Progreso de 4 Pasos -->
            <div class="mb-10">
                <ol class="relative grid grid-cols-4 gap-2 sm:gap-4">
                    <div class="absolute left-[12.5%] right-[12.5%] top-5 h-0.5 -translate-y-1/2 bg-border sm:top-6" aria-hidden="true" />
                    <li
                        v-for="item in steps"
                        :key="item.n"
                        class="relative z-10 flex flex-col items-center gap-2 text-center cursor-pointer"
                        @click="item.n < step ? step = item.n : null"
                    >
                        <div
                            class="grid h-10 w-10 place-items-center rounded-full border-2 transition-all sm:h-12 sm:w-12"
                            :class="step === item.n
                                ? 'border-primary bg-primary text-primary-foreground shadow-soft'
                                : step > item.n
                                ? 'border-primary/40 bg-card text-primary'
                                : 'border-border bg-card text-secondary/60'"
                        >
                            <Check v-if="step > item.n" class="h-5 w-5" />
                            <component :is="item.icon" v-else class="h-5 w-5" />
                        </div>
                        <span
                            class="text-[11px] font-semibold tracking-tight sm:text-xs"
                            :class="step >= item.n ? 'text-secondary' : 'text-muted-foreground'"
                        >
                            {{ item.label }}
                        </span>
                    </li>
                </ol>
            </div>

            <form @submit.prevent="submit">
                <FormErrorSummary :fields="missingSummary" class="mb-5" />
                <!-- ════════════ PASO 1: DATOS DEL VEHÍCULO ════════════ -->
                <div v-if="step === 1" class="space-y-6 rounded-[28px] border border-border bg-card p-6 shadow-soft sm:p-8">
                    <div>
                        <h2 class="text-xl font-black text-secondary sm:text-2xl">Datos del auto</h2>
                        <p class="mt-1 text-xs text-muted-foreground sm:text-sm">Selecciona las características de tu vehículo.</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label class="text-xs font-bold text-secondary">Año *</Label>
                            <select v-model.number="form.year" data-field="year" :class="fieldStateClass('year')">
                                <option v-for="a in vehicleYears" :key="a" :value="a">{{ a }}</option>
                            </select>
                            <p v-if="errorFor('year')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('year') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Marca *</Label>
                            <select
                                v-model="form.brand_id"
                                data-field="brand_id"
                                :disabled="!form.year"
                                :class="fieldStateClass('brand_id')"
                                @change="form.model_id = ''; form.version_id = ''"
                            >
                                <option value="">{{ form.year ? 'Selecciona la marca' : 'Selecciona el año primero' }}</option>
                                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                            <p v-if="errorFor('brand_id')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('brand_id') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Modelo *</Label>
                            <select v-model="form.model_id" data-field="model_id" :disabled="!form.brand_id" :class="fieldStateClass('model_id')" @change="form.version_id = ''">
                                <option value="">{{ form.brand_id ? 'Selecciona el modelo' : 'Selecciona la marca primero' }}</option>
                                <option v-for="m in models" :key="m.id" :value="m.id">{{ m.name }}</option>
                            </select>
                            <p v-if="errorFor('model_id')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('model_id') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Versión *</Label>
                            <select
                                v-model="form.version_id"
                                data-field="version_id"
                                :disabled="!form.model_id || versionsLoading || versions.length === 0"
                                :class="fieldStateClass('version_id')"
                            >
                                <option value="">
                                    {{ !form.model_id
                                        ? 'Selecciona el modelo primero'
                                        : versionsLoading
                                        ? 'Cargando versiones…'
                                        : versions.length
                                        ? 'Selecciona la versión'
                                        : 'Sin versiones disponibles' }}
                                </option>
                                <option v-for="version in versions" :key="version.id" :value="version.id">{{ version.name }}</option>
                            </select>
                            <p v-if="versionsError" class="mt-1 text-[11px] font-semibold text-destructive">{{ versionsError }}</p>
                            <p v-if="errorFor('version_id')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('version_id') }}</p>
                            <button
                                v-if="!versionsLoading && versions.length === 0 && form.model_id"
                                type="button"
                                class="mt-1 text-[11px] font-bold text-primary hover:underline"
                                @click="loadVersions(true)"
                            >
                                Reintentar
                            </button>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Tipo de carrocería</Label>
                            <select v-model="form.body" :class="fieldClass">
                                <option v-for="body in bodyOptions" :key="body" :value="body">{{ body }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Transmisión</Label>
                            <select v-model="form.transmission" :class="fieldClass">
                                <option v-for="transmission in transmissionOptions" :key="transmission" :value="transmission">{{ transmission }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Combustible</Label>
                            <select v-model="form.fuel" :class="fieldClass">
                                <option v-for="fuel in fuelOptions" :key="fuel" :value="fuel">{{ fuel }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Color exterior</Label>
                            <select v-model="form.color" :class="fieldClass">
                                <option v-for="color in exteriorColorOptions" :key="color" :value="color">{{ color }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Color interior</Label>
                            <select v-model="form.interior_color" :class="fieldClass">
                                <option value="">Selecciona una opción</option>
                                <option v-for="color in interiorColorOptions" :key="color" :value="color">{{ color }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Kilometraje *</Label>
                            <MoneyInput v-model="form.km" data-field="km" :min="0" placeholder="ej. 45,000" :class="fieldStateClass('km')" />
                            <p v-if="errorFor('km')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('km') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Tipo de factura</Label>
                            <select v-model="form.invoice_type" :class="fieldClass">
                                <option value="">Selecciona una opción</option>
                                <option v-for="type in invoiceOptions" :key="type" :value="type">{{ invoiceLabel(type) }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Número de dueños</Label>
                            <select v-model.number="form.owners_count" :class="fieldClass">
                                <option value="">Selecciona una opción</option>
                                <option v-for="owner in ownerOptions" :key="owner" :value="owner">{{ owner }}</option>
                            </select>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Seguro de auto</Label>
                            <select v-model="form.insurance_status" :class="fieldClass">
                                <option value="">Selecciona una opción</option>
                                <option v-for="status in insuranceOptionsList" :key="status" :value="status">{{ insuranceLabel(status) }}</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <Label class="text-xs font-bold text-secondary">Descripción *</Label>
                            <span class="text-[11px] text-muted-foreground" :class="form.description.length < 20 ? 'text-destructive font-bold' : ''">
                                {{ form.description.length }} / mín. 20 caracteres
                            </span>
                        </div>
                        <textarea
                            v-model="form.description"
                            data-field="description"
                            rows="5"
                            placeholder="Cuéntanos detalles relevantes: equipamiento, mantenimientos, etc."
                            class="mt-1.5 min-h-[130px] w-full rounded-[22px] border border-input bg-[#FAF9F7] p-4 text-sm text-secondary outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20"
                            :class="hasError('description') ? 'border-destructive ring-2 ring-destructive/20' : ''"
                        />
                        <p v-if="errorFor('description')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('description') }}</p>
                    </div>

                    <!-- ¿Aceptas cambios? -->
                    <div class="rounded-[22px] border border-border bg-card p-6 sm:p-7">
                        <h3 class="text-sm font-black uppercase tracking-wide text-secondary">¿Aceptas cambios?</h3>
                        <p class="mt-1 text-xs text-muted-foreground sm:text-sm">
                            Indica si estarías dispuesto a aceptar otro auto como parte del pago.
                        </p>
                        <div class="mt-4 sm:w-1/2">
                            <Label class="text-xs font-bold text-secondary">¿Aceptas cambios?</Label>
                            <select v-model="acceptsTrade" :class="fieldClass">
                                <option value="0">No</option>
                                <option value="1">Sí</option>
                            </select>
                        </div>
                        <div v-if="form.accepts_trade" class="mt-4">
                            <Label class="text-xs font-bold text-secondary">Preferencia de cambio</Label>
                            <Input v-model="form.trade_preference" placeholder="Ej. Acepto sedán menor valor y diferencia a favor" :class="fieldClass" />
                        </div>
                    </div>

                    <!-- Datos legales -->
                    <div class="rounded-[22px] border border-emerald-200 bg-emerald-50/70 p-6 sm:p-7">
                        <div class="flex items-start gap-3">
                            <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-600">
                                <ClipboardCheck class="h-5 w-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm font-black uppercase tracking-wide text-emerald-800">Datos legales (opcionales)</h3>
                                <p class="mt-1 text-xs leading-relaxed text-emerald-900/70 sm:text-sm">
                                    No se muestran a los usuarios. Se usan únicamente para revisión legal de tu auto.
                                    Al completar al menos uno, tu publicación recibe la etiqueta de Verificado.
                                </p>
                            </div>
                        </div>
                        <div class="mt-5 grid gap-4 sm:grid-cols-3">
                            <div>
                                <Label class="text-xs font-bold text-secondary">NIV</Label>
                                <Input v-model="form.vin" placeholder="17 caracteres" maxlength="17" :class="fieldClass" />
                            </div>
                            <div>
                                <Label class="text-xs font-bold text-secondary">Número de serie</Label>
                                <Input v-model="form.serial_number" placeholder="opcional" :class="fieldClass" />
                            </div>
                            <div>
                                <Label class="text-xs font-bold text-secondary">Placas</Label>
                                <Input v-model="form.plates" placeholder="opcional" :class="fieldClass" />
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-border pt-6">
                        <span />
                        <Button
                            type="button"
                            variant="hero"
                            class="gap-1.5 rounded-full px-6 shadow-glow"
                            :disabled="form.processing"
                            @click="nextStep"
                        >
                            Continuar <ChevronRight class="h-4 w-4" />
                        </Button>
                    </div>
                </div>

                <!-- ════════════ PASO 2: PRECIO Y CONDICIÓN ════════════ -->
                <div v-if="step === 2" class="space-y-6 rounded-[28px] border border-border bg-card p-6 shadow-soft sm:p-8">
                    <div>
                        <h2 class="text-xl font-black text-secondary sm:text-2xl">Precio y ubicación</h2>
                        <p class="mt-1 text-xs text-muted-foreground sm:text-sm">Define el valor de tu auto y dónde se encuentra.</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label class="text-xs font-bold text-secondary">Precio del auto (MXN) *</Label>
                            <div class="relative mt-1.5">
                                 <MoneyInput v-model="form.price" data-field="price" :min="1000" :class="`${fieldStateClass('price')} mt-0 pr-16`" />
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-xs font-bold text-muted-foreground">MXN</span>
                            </div>
                            <p v-if="errorFor('price')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('price') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Ciudad *</Label>
                            <Input v-model="form.city" data-field="city" placeholder="Ej. Monterrey, NL" :class="fieldStateClass('city')" />
                            <p v-if="errorFor('city')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('city') }}</p>
                        </div>

                        <div>
                            <Label class="text-xs font-bold text-secondary">Estado</Label>
                            <Input v-model="form.state" placeholder="Ej. Nuevo León" :class="fieldClass" />
                        </div>

                        <div class="sm:col-span-2">
                            <Label class="text-xs font-bold text-secondary">WhatsApp de contacto *</Label>
                            <PhoneInput v-model="form.contact_whatsapp" data-field="contact_whatsapp" placeholder="81 1234 5678" :class="fieldStateClass('contact_whatsapp')" />
                            <p class="mt-1 text-[11px] text-muted-foreground">Los compradores interesados podrán contactarte directamente por WhatsApp.</p>
                            <p v-if="errorFor('contact_whatsapp')" class="mt-1 text-xs font-medium text-destructive">{{ errorFor('contact_whatsapp') }}</p>
                        </div>
                    </div>

                    <!-- Precio sugerido Libro Azul (Guía EBC) -->
                    <div v-if="shouldShowMarket" class="rounded-2xl border border-blue-500/30 bg-blue-500/5 p-4 text-xs text-secondary flex items-start gap-3">
                        <Info class="h-5 w-5 text-blue-600 shrink-0 mt-0.5" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-black text-blue-700">
                                    {{ priceMarket?.source_label || 'Libro Azul (Guía EBC)' }}
                                </p>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="rounded-full bg-blue-500/10 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-700">México · MXN</span>
                                    <span
                                        v-if="priceMarket?.match_level && priceMarket.match_level !== 'none'"
                                        class="rounded-full bg-blue-500/10 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-700"
                                    >
                                        {{ priceMarket.match_level === 'version' ? 'Versión exacta' : 'Modelo y año' }}
                                    </span>
                                    <span v-if="priceMarket && priceMarket.suggested" class="rounded-full bg-blue-500/10 px-2 py-0.5 text-[10px] font-bold uppercase text-blue-700">
                                        Confianza {{ confidenceLabel(priceMarket.confidence) }}
                                    </span>
                                </div>
                            </div>

                            <p v-if="marketLoading" class="mt-1.5 flex items-center gap-2 text-muted-foreground">
                                <LoaderCircle class="h-3.5 w-3.5 animate-spin" /> Consultando el Libro Azul (Guía EBC) en pesos mexicanos…
                            </p>

                            <template v-else-if="priceMarket && priceMarket.suggested">
                                <p class="mt-1.5 text-muted-foreground">
                                    Precio sugerido <strong class="text-sm text-blue-700">{{ formatPrice(priceMarket.suggested) }} MXN</strong>
                                    <span v-if="priceMarket.km_adjusted && priceMarket.km !== null && priceMarket.km !== undefined" class="text-muted-foreground/80">
                                        · Ajustado a {{ new Intl.NumberFormat('es-MX').format(priceMarket.km) }} km
                                    </span>
                                </p>
                                <div v-if="priceMarket.buy_price || priceMarket.sell_price" class="mt-2 grid gap-2 sm:grid-cols-2">
                                    <div v-if="priceMarket.buy_price" class="rounded-xl border border-blue-500/20 bg-background/80 px-3 py-2">
                                        <p class="text-[10px] font-bold uppercase tracking-wide text-muted-foreground">Compra (toma / lote)</p>
                                        <p class="mt-0.5 text-sm font-black text-secondary">{{ formatPrice(priceMarket.buy_price) }} MXN</p>
                                    </div>
                                    <div v-if="priceMarket.sell_price" class="rounded-xl border border-blue-500/20 bg-background/80 px-3 py-2">
                                        <p class="text-[10px] font-bold uppercase tracking-wide text-muted-foreground">Venta sugerida (público)</p>
                                        <p class="mt-0.5 text-sm font-black text-blue-700">{{ formatPrice(priceMarket.sell_price) }} MXN</p>
                                    </div>
                                </div>
                                <p class="mt-1.5 text-muted-foreground">
                                    Rango típico <strong>{{ formatPrice(priceMarket.p25 ?? 0) }}</strong> – <strong>{{ formatPrice(priceMarket.p75 ?? 0) }}</strong>
                                    <span class="text-muted-foreground/70"> · Mín. {{ formatPrice(priceMarket.min ?? 0) }} · Máx. {{ formatPrice(priceMarket.max ?? 0) }}</span>
                                </p>
                                <p class="mt-1 text-muted-foreground">
                                    {{ priceMarket.source_count }} fuente(s){{ priceMarket.sources?.length ? ` (${priceMarket.sources.join(', ')})` : '' }} · {{ priceMarket.cached ? 'caché' : 'consulta reciente' }}
                                </p>
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        class="rounded-full bg-blue-600 px-3 py-1.5 font-bold text-white hover:opacity-90"
                                        @click="form.price = priceMarket.suggested ?? 0; form.price_confirmed = true"
                                    >
                                        Usar precio Libro Azul {{ formatPrice(priceMarket.suggested) }}
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-full border border-blue-500/30 bg-background px-3 py-1.5 font-bold text-blue-700 hover:bg-blue-500/10"
                                        @click="loadMarketPrice(true)"
                                    >
                                        <RefreshCw class="h-3 w-3" /> Actualizar
                                    </button>
                                </div>
                            </template>

                            <div v-else class="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-muted-foreground">
                                <span>{{ marketError || 'Libro Azul no tiene una valuación para este vehículo. Captura tu precio manualmente.' }}</span>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-full border border-blue-500/30 bg-background px-3 py-1 font-bold text-blue-700 hover:bg-blue-500/10"
                                    @click="loadMarketPrice(true)"
                                >
                                    <RefreshCw class="h-3 w-3" /> Reintentar
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Comparables internos (referencia secundaria) -->
                    <div v-if="comparablesLoading" class="rounded-2xl border border-border bg-muted/30 p-4 text-xs text-muted-foreground">
                        <p class="flex items-center gap-2 font-bold">
                            <LoaderCircle class="h-4 w-4 animate-spin" /> Calculando referencia de WeCar…
                        </p>
                    </div>

                    <div v-else-if="priceComparables && priceComparables.samples > 0" class="rounded-2xl border border-border bg-muted/30 p-4 text-xs text-secondary flex items-start gap-3">
                        <Info class="h-5 w-5 text-muted-foreground shrink-0 mt-0.5" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-black">Referencia WeCar (catálogo interno)</p>
                                <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold uppercase text-muted-foreground">
                                    Confianza {{ confidenceLabel(priceComparables.confidence) }}
                                </span>
                            </div>
                            <p class="mt-1 text-muted-foreground">
                                Basado en <strong>{{ priceComparables.samples }}</strong> autos similares
                                {{ priceComparables.scope === 'version' ? 'con la misma versión' : 'del mismo modelo' }}{{ priceComparables.year_scope === 'range' ? ' (incluye años cercanos)' : ` (${form.year})` }}.
                            </p>
                            <p class="mt-1 text-muted-foreground">
                                Rango típico <strong>{{ formatPrice(priceComparables.p25 ?? 0) }}</strong> – <strong>{{ formatPrice(priceComparables.p75 ?? 0) }}</strong>
                                <span class="text-muted-foreground/70"> · Mín. {{ formatPrice(priceComparables.min ?? 0) }} · Máx. {{ formatPrice(priceComparables.max ?? 0) }}</span>
                            </p>
                            <p v-if="priceComparables.samples < 3" class="mt-1 font-semibold text-amber-600">
                                Pocos comparables; usa esta referencia con cautela.
                            </p>
                        </div>
                    </div>

                    <div v-else-if="comparablesError" class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 text-xs text-amber-700">
                        {{ comparablesError }}
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-border pt-6">
                        <Button
                            type="button"
                            variant="outline"
                            class="gap-1.5 rounded-full"
                            @click="step--"
                        >
                            <ChevronLeft class="h-4 w-4" /> Atrás
                        </Button>
                        <Button
                            type="button"
                            variant="hero"
                            class="gap-1.5 rounded-full px-6 shadow-glow"
                            :disabled="form.processing"
                            @click="nextStep"
                        >
                            Continuar <ChevronRight class="h-4 w-4" />
                        </Button>
                    </div>
                </div>

                <!-- ════════════ PASO 3: FOTOS ════════════ -->
                <div v-if="step === 3" class="space-y-6 rounded-[28px] border border-border bg-card p-6 shadow-soft sm:p-8">
                    <div>
                        <h2 class="text-xl font-black text-secondary sm:text-2xl">Imágenes del auto</h2>
                        <p class="mt-1 text-xs text-muted-foreground sm:text-sm">Sube hasta 12 fotos nítidas (la primera foto será la portada).</p>
                    </div>

                    <div class="rounded-2xl border-2 border-dashed bg-muted/20 p-8 text-center transition" :class="hasError('images') ? 'border-destructive' : 'border-border hover:border-primary/50'">
                        <Upload class="h-10 w-10 text-muted-foreground mx-auto" />
                        <p class="mt-3 text-sm font-bold text-secondary">Arrastra y suelta tus fotos aquí, o selecciónalas</p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Formatos JPG, PNG o WebP. Se optimizan automáticamente al seleccionarlas (máx. 8 MB por imagen).
                        </p>
                        <label class="mt-4 inline-flex cursor-pointer items-center gap-2 rounded-full bg-primary px-4 py-2.5 text-xs font-bold text-primary-foreground shadow-soft transition hover:bg-primary/90" data-field="images" tabindex="0">
                            <LoaderCircle v-if="compressingImages" class="h-4 w-4 animate-spin" />
                            <ImagePlus v-else class="h-4 w-4" />
                            {{ compressingImages ? 'Optimizando fotos…' : 'Seleccionar fotos' }}
                            <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="hidden" :disabled="compressingImages" @change="onFiles" />
                        </label>
                        <p v-if="form.images.length" class="mt-2 text-[11px] text-muted-foreground">
                            Peso total optimizado: <strong>{{ totalUploadMb }} MB</strong> ({{ form.images.length }}/12 fotos)
                        </p>
                        <p v-if="errorFor('images')" class="mt-2 text-xs font-medium text-destructive">{{ errorFor('images') }}</p>
                    </div>

                    <div v-if="existingImages.length" class="mt-6">
                        <p class="text-xs font-bold text-muted-foreground mb-3">Fotos actuales ({{ existingImages.length }}):</p>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div v-for="image in existingImages" :key="image" class="group relative aspect-[4/3] overflow-hidden rounded-2xl border border-border bg-muted shadow-soft">
                                <img :src="image" alt="Foto actual" class="h-full w-full object-cover" />
                                <span v-if="primaryImage === image" class="absolute left-2 top-2 rounded-md bg-primary px-2 py-0.5 text-[10px] font-black text-primary-foreground shadow-soft">Portada</span>
                                <button
                                    v-else
                                    type="button"
                                    class="absolute left-2 top-2 rounded-md bg-black/60 px-2 py-0.5 text-[10px] font-bold text-white opacity-0 transition group-hover:opacity-100"
                                    @click="setPrimaryImage(image)"
                                >
                                    Hacer portada
                                </button>
                                <button
                                    type="button"
                                    class="absolute right-2 top-2 grid h-7 w-7 place-items-center rounded-full bg-black/70 text-white opacity-0 transition hover:bg-destructive group-hover:opacity-100"
                                    @click="removeExistingImage(image)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="form.images.length" class="mt-6">
                        <p class="text-xs font-bold text-muted-foreground mb-3">
                            Fotos nuevas ({{ form.images.length }}):
                        </p>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div
                                v-for="(url, idx) in previewUrls"
                                :key="idx"
                                class="relative aspect-[4/3] rounded-2xl overflow-hidden border border-border bg-muted group shadow-soft"
                            >
                                <img :src="url" alt="Preview" class="h-full w-full object-cover" />
                                <span
                                    v-if="primaryImage === `new:${idx}`"
                                    class="absolute left-2 top-2 rounded-md bg-primary px-2 py-0.5 text-[10px] font-black text-primary-foreground shadow-soft"
                                >
                                    Portada
                                </span>
                                <button
                                    v-else
                                    type="button"
                                    class="absolute left-2 top-2 rounded-md bg-black/60 px-2 py-0.5 text-[10px] font-bold text-white opacity-0 transition group-hover:opacity-100"
                                    @click="setPrimaryImage(`new:${idx}`)"
                                >
                                    Hacer portada
                                </button>
                                <button
                                    type="button"
                                    class="absolute right-2 top-2 grid h-7 w-7 place-items-center rounded-full bg-black/70 text-white opacity-0 group-hover:opacity-100 transition hover:bg-destructive"
                                    @click="removeImage(idx)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-border pt-6">
                        <Button type="button" variant="outline" class="gap-1.5 rounded-full" @click="step--">
                            <ChevronLeft class="h-4 w-4" /> Atrás
                        </Button>
                        <Button
                            type="button"
                            variant="hero"
                            class="gap-1.5 rounded-full px-6 shadow-glow"
                            :disabled="form.processing"
                            @click="nextStep"
                        >
                            Continuar <ChevronRight class="h-4 w-4" />
                        </Button>
                    </div>
                </div>

                <!-- ════════════ PASO 4: PLANES Y PUBLICACIÓN ════════════ -->
                <div v-if="step === 4" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
                    <div class="space-y-6 rounded-[28px] border border-border bg-card p-6 shadow-soft sm:p-8">
                        <div>
                            <h2 class="text-xl font-black text-secondary sm:text-2xl">{{ editMode ? 'Revisa y guarda tus cambios' : coveredPlan ? 'Confirma tu publicación' : 'Elige tu plan de publicación' }}</h2>
                            <p class="mt-1 text-xs text-muted-foreground sm:text-sm">{{ editMode ? 'Verifica la información antes de guardar. No se modificarán tu plan ni tus cobros.' : coveredPlan ? 'Tu plan ya está activo y cubre esta publicación.' : 'Selecciona el nivel de visibilidad para tu anuncio.' }}</p>
                        </div>

                        <div v-if="isAdmin" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm font-semibold text-emerald-700">
                            Modo administrador: la publicación no genera cobro ni suscripción.
                        </div>

                        <div v-if="!editMode && activePlan" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-sm text-emerald-800">
                            <p class="font-black">Plan activo: {{ activePlan.name }}</p>
                            <p class="mt-1 text-xs">
                                Publicaciones usadas: <strong>{{ activePlan.used_cars }} / {{ activePlan.max_cars }}</strong>.
                                No se generará un cobro adicional.
                            </p>
                            <p v-if="activePlan.used_cars >= activePlan.max_cars" class="mt-2 text-xs font-bold text-destructive">
                                Alcanzaste el límite de autos. Renueva o cambia de plan antes de publicar.
                            </p>
                        </div>

                        <div v-if="!editMode && agencyPlan" class="rounded-2xl border p-4 text-sm" :class="agencyPlan.active ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-800' : 'border-destructive/30 bg-destructive/10 text-destructive'">
                            <p class="font-black">Plan de agencia: {{ agencyPlan.name }}</p>
                            <p class="mt-1 text-xs">
                                Publicaciones usadas: <strong>{{ agencyPlan.used_cars }} / {{ agencyPlan.max_cars }}</strong>.
                                La publicación no genera un cobro individual.
                            </p>
                            <p v-if="!agencyPlan.active" class="mt-2 text-xs font-bold">
                                El plan de la agencia venció. Renueva desde Facturación antes de publicar.
                            </p>
                            <p v-else-if="agencyPlan.used_cars >= agencyPlan.max_cars" class="mt-2 text-xs font-bold">
                                La agencia alcanzó su límite de autos. Actualiza el plan para publicar más.
                            </p>
                        </div>

                        <div v-if="!editMode && !coveredPlan" class="grid gap-5 md:grid-cols-3">
                            <div
                                v-for="plan in plans.filter(p => !p.key_name.startsWith('search_') && !p.key_name.startsWith('membresia_'))"
                                :key="plan.id"
                                class="rounded-3xl border p-6 cursor-pointer transition-all duration-300 relative flex flex-col justify-between"
                                :class="form.plan_key === plan.key_name
                                    ? 'border-primary ring-2 ring-primary/40 bg-accent/40 shadow-elegant -translate-y-1'
                                    : 'border-border bg-card hover:border-primary/40'"
                                @click="form.plan_key = plan.key_name"
                            >
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-black uppercase tracking-wider text-primary">{{ plan.name }}</span>
                                        <span
                                            class="grid h-5 w-5 place-items-center rounded-full border"
                                            :class="form.plan_key === plan.key_name ? 'border-primary bg-primary text-primary-foreground' : 'border-border'"
                                        >
                                            <Check v-if="form.plan_key === plan.key_name" class="h-3 w-3" />
                                        </span>
                                    </div>
                                    <p class="mt-3 text-3xl font-black text-secondary">
                                        {{ isAdmin || plan.price === 0 ? 'Gratis' : formatPrice(plan.price) }}
                                    </p>
                                    <p class="mt-1 text-xs text-muted-foreground">{{ plan.duration || '30 días' }} de exposición activa</p>
                                </div>

                                <div class="mt-6 border-t border-border/60 pt-4 text-xs space-y-2 text-secondary/80">
                                    <p class="flex items-center gap-2">
                                        <CheckCircle2 class="h-4 w-4 text-emerald-500 shrink-0" /> Hasta {{ plan.max_cars }} auto publicado
                                    </p>
                                    <p class="flex items-center gap-2">
                                        <CheckCircle2 class="h-4 w-4 text-emerald-500 shrink-0" /> Fotos y ficha técnica completa
                                    </p>
                                    <p v-if="plan.highlight" class="flex items-center gap-2 font-bold text-primary">
                                        <Sparkles class="h-4 w-4 text-primary shrink-0" /> Posición destacada en catálogo
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Opciones de pago configuradas por el administrador -->
                        <div v-if="!editMode && requiresMethodSelection" class="rounded-2xl border border-border bg-card p-5 space-y-4">
                            <div>
                                <h3 class="text-sm font-black text-secondary">Elige tu método de pago</h3>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Solo mostramos las pasarelas activas y configuradas en este momento.
                                </p>
                            </div>

                            <div v-if="paymentOptions.length" class="grid gap-3 sm:grid-cols-2">
                                <button
                                    v-for="option in paymentOptions"
                                    :key="option.key"
                                    type="button"
                                    :aria-pressed="form.payment_method === option.key"
                                    class="flex items-start justify-between gap-3 rounded-2xl border p-4 text-left transition"
                                    :class="
                                        form.payment_method === option.key
                                            ? 'border-primary bg-accent/40 ring-2 ring-primary/30'
                                            : 'border-border bg-background hover:border-primary/40'
                                    "
                                    @click="form.payment_method = option.key"
                                >
                                    <div class="flex items-start gap-3">
                                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                                            <component :is="paymentMethodIcon(option.key)" class="h-4 w-4" />
                                        </span>
                                        <div class="space-y-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-sm font-bold text-secondary">{{ option.label }}</span>
                                                <span
                                                    v-if="option.badge"
                                                    class="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold uppercase text-primary"
                                                >
                                                    {{ option.badge }}
                                                </span>
                                            </div>
                                            <p class="text-xs text-muted-foreground">{{ option.description }}</p>
                                        </div>
                                    </div>
                                    <span
                                        class="mt-1 grid h-5 w-5 shrink-0 place-items-center rounded-full border"
                                        :class="
                                            form.payment_method === option.key
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border'
                                        "
                                    >
                                        <Check v-if="form.payment_method === option.key" class="h-3 w-3" />
                                    </span>
                                </button>
                            </div>

                            <div
                                v-else
                                class="flex items-start gap-2.5 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-xs text-amber-800"
                            >
                                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                                <span>
                                    No hay métodos de pago habilitados o configurados por el administrador en este momento. Selecciona un plan gratuito o contacta a soporte.
                                </span>
                            </div>

                            <p v-if="form.errors.payment_method" class="text-xs font-bold text-destructive">
                                {{ form.errors.payment_method }}
                            </p>
                        </div>

                        <!-- Resumen final de cobro -->
                        <div v-if="!editMode" class="rounded-2xl bg-secondary p-5 text-white flex flex-col sm:flex-row items-center justify-between gap-4">
                            <div>
                                <p class="text-xs text-white/70">{{ isAdmin ? 'Costo de publicación:' : coveredPlan ? 'Costo de publicación:' : 'Total a pagar al publicar:' }}</p>
                                <p class="text-2xl font-black text-primary">
                                    {{ coveredPlan ? 'Incluido en tu plan' : finalPlanPrice === 0 ? 'Gratis' : formatPrice(finalPlanPrice) }}
                                </p>
                                <p v-if="isAdmin" class="text-[11px] text-white/60">
                                    Sin cargo por ser administrador. No se creará una suscripción.
                                </p>
                                <p v-else-if="finalPlanPrice > 0" class="text-[11px] text-white/60">
                                    {{
                                        selectedPaymentOption
                                            ? `Se abrirá ${selectedPaymentOption.label} tras confirmar.`
                                            : 'Necesitas un método de pago activo para continuar.'
                                    }}
                                </p>
                            </div>

                            <Button
                                type="submit"
                                variant="hero"
                                size="lg"
                                class="w-full gap-2 rounded-full shadow-elegant font-bold sm:w-auto"
                                :disabled="form.processing || (requiresMethodSelection && !form.payment_method)"
                            >
                                <LoaderCircle v-if="form.processing" class="h-5 w-5 animate-spin" />
                                <span v-else>{{ editMode ? 'Guardar cambios' : isAdmin ? 'Publicar auto sin cargo' : coveredPlan ? 'Publicar con mi plan' : 'Confirmar y publicar auto' }}</span>
                            </Button>
                        </div>

                        <div v-if="editMode" class="rounded-2xl bg-secondary p-5 text-white">
                            <p class="text-xs text-white/70">Edición de publicación</p>
                            <p class="mt-1 text-lg font-black text-primary">Los cambios se guardarán sin alterar tu plan ni tus cobros.</p>
                            <Button type="submit" variant="hero" size="lg" class="mt-4 w-full gap-2 rounded-full font-bold" :disabled="form.processing">
                                <LoaderCircle v-if="form.processing" class="h-5 w-5 animate-spin" />
                                <span v-else>Guardar cambios</span>
                            </Button>
                        </div>

                        <div class="flex items-center justify-between gap-3 border-t border-border pt-6">
                            <Button type="button" variant="outline" class="gap-1.5 rounded-full" @click="step--">
                                <ChevronLeft class="h-4 w-4" /> Atrás
                            </Button>
                            <span />
                        </div>
                    </div>

                    <!-- Vista previa del anuncio -->
                    <aside class="space-y-3 lg:sticky lg:top-24">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-black uppercase tracking-wider text-secondary">Vista previa</p>
                            <span class="rounded-full bg-primary/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-primary">
                                {{ selectedPlan?.name || 'Tu anuncio' }}
                            </span>
                        </div>

                        <div class="overflow-hidden rounded-[24px] border border-border bg-card shadow-soft">
                            <div class="relative aspect-[4/3] bg-muted">
                                <img
                                    v-if="previewImage"
                                    :src="previewImage"
                                    alt="Vista previa del auto"
                                    class="h-full w-full object-cover"
                                />
                                <div v-else class="grid h-full place-items-center text-muted-foreground">
                                    <div class="flex flex-col items-center gap-2">
                                        <ImagePlus class="h-8 w-8" />
                                        <span class="text-[11px] font-semibold">Agrega fotos en el paso anterior</span>
                                    </div>
                                </div>

                                <span
                                    v-if="selectedPlan?.highlight"
                                    class="absolute left-3 top-3 rounded-full bg-primary px-2.5 py-1 text-[10px] font-black uppercase text-primary-foreground shadow-soft"
                                >
                                    Destacado
                                </span>
                                <span
                                    v-if="previewVerified"
                                    class="absolute right-3 top-3 inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-1 text-[10px] font-bold text-white shadow-soft"
                                >
                                    <ShieldCheck class="h-3 w-3" /> Verificado
                                </span>
                                <span
                                    v-if="form.images.length"
                                    class="absolute bottom-3 right-3 inline-flex items-center gap-1 rounded-full bg-secondary/80 px-2 py-0.5 text-[10px] font-bold text-white"
                                >
                                    <Camera class="h-3 w-3" /> {{ form.images.length }}
                                </span>
                            </div>

                            <div class="p-5">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-primary">
                                    {{ selectedBrand?.name || 'Marca' }}
                                </p>
                                <h3 class="mt-1 line-clamp-2 text-sm font-black leading-snug text-secondary">{{ previewTitle }}</h3>
                                <p class="mt-2 text-xl font-black text-secondary">{{ formatPrice(Number(form.price) || 0) }}</p>

                                <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] font-semibold text-muted-foreground">
                                    <span>{{ form.km ? `${new Intl.NumberFormat('es-MX').format(Number(form.km))} km` : 'Sin km' }}</span>
                                    <span v-if="form.transmission">{{ form.transmission }}</span>
                                    <span v-if="form.fuel">{{ form.fuel }}</span>
                                    <span v-if="form.body">{{ form.body }}</span>
                                </div>

                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-secondary">{{ form.year }}</span>
                                    <span v-if="form.accepts_trade" class="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary">Acepta cambios</span>
                                    <span v-if="form.invoice_type" class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-secondary">{{ invoiceLabel(form.invoice_type) }}</span>
                                    <span v-if="form.insurance_status" class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-secondary">Seguro: {{ insuranceLabel(form.insurance_status) }}</span>
                                </div>

                                <p v-if="form.city" class="mt-3 flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <MapPin class="h-3.5 w-3.5" /> {{ form.city }}
                                </p>
                            </div>
                        </div>

                        <p class="px-1 text-center text-[11px] leading-relaxed text-muted-foreground">
                            Así se verá tu publicación en el catálogo de WeCar.
                        </p>
                    </aside>
                </div>
            </form>
            </section>
        </div>
    </component>
</template>
