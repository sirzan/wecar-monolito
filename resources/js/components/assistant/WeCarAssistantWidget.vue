<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    Calculator,
    Car as CarIcon,
    ExternalLink,
    Landmark,
    LoaderCircle,
    MapPin,
    RotateCcw,
    Send,
    Sparkles,
    X,
} from '@lucide/vue';
import { useAssistantChat, type AssistantMessage } from '@/composables/useAssistantChat';
import { useCompareStore } from '@/stores/compare';

interface TextSegment {
    text: string;
    bold: boolean;
}

const {
    isOpen,
    messages,
    loading,
    error,
    pageContext,
    initialQuickReplies,
    open,
    close,
    resetConversation,
    sendMessage,
    sendQuickReply,
    askToFinanceCar,
} = useAssistantChat();

const compare = useCompareStore();
const hasCompareSelection = computed(() => compare.count > 0);

const draft = ref('');
const messagesContainer = ref<HTMLElement | null>(null);
const inputRef = ref<HTMLTextAreaElement | null>(null);

function formatCurrency(value: number | null | undefined): string {
    if (typeof value !== 'number' || Number.isNaN(value) || value <= 0) {
        return 'Consultar';
    }

    return `$${Math.round(value).toLocaleString('es-MX')}`;
}

function formatKm(value: number | null | undefined): string | null {
    if (typeof value !== 'number' || Number.isNaN(value) || value < 0) {
        return null;
    }

    return `${Math.round(value).toLocaleString('es-MX')} km`;
}

function parseLines(text: string): TextSegment[][] {
    return text
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line.length > 0)
        .map((line) => {
            const cleaned = line.replace(/^[-•*]\s+/, '• ');
            const parts: TextSegment[] = [];
            const regex = /\*\*([^*]+)\*\*/g;
            let lastIndex = 0;
            let match: RegExpExecArray | null = regex.exec(cleaned);

            while (match !== null) {
                if (match.index > lastIndex) {
                    parts.push({ text: cleaned.slice(lastIndex, match.index), bold: false });
                }
                parts.push({ text: match[1], bold: true });
                lastIndex = regex.lastIndex;
                match = regex.exec(cleaned);
            }

            if (lastIndex < cleaned.length) {
                parts.push({ text: cleaned.slice(lastIndex), bold: false });
            }

            return parts.length > 0 ? parts : [{ text: cleaned, bold: false }];
        });
}

function isLatestAssistant(index: number, msg: AssistantMessage): boolean {
    return msg.role === 'assistant' && index === messages.value.length - 1;
}

async function scrollToBottom(): Promise<void> {
    await nextTick();
    if (messagesContainer.value) {
        messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
    }
}

async function handleSubmit(): Promise<void> {
    const value = draft.value.trim();
    if (!value || loading.value) {
        return;
    }

    draft.value = '';
    if (inputRef.value) {
        inputRef.value.style.height = 'auto';
    }
    await sendMessage(value);
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
        if (event.isComposing || event.keyCode === 229) {
            return;
        }

        event.preventDefault();
        void handleSubmit();
    }
}

function handleInputResize(event: Event): void {
    const target = event.target as HTMLTextAreaElement;
    target.style.height = 'auto';
    target.style.height = `${Math.min(target.scrollHeight, 104)}px`;
}

function handleQuickReply(prompt: string): void {
    if (loading.value) {
        return;
    }

    void sendQuickReply(prompt);
}

function handleGlobalKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isOpen.value) {
        close();
    }
}

watch(
    () => [messages.value.length, loading.value, isOpen.value],
    () => {
        if (isOpen.value) {
            void scrollToBottom();
        }
    },
);

watch(isOpen, async (opened) => {
    if (opened) {
        await nextTick();
        void scrollToBottom();
        inputRef.value?.focus();
    }
});

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
});
</script>

<template>
    <div class="pointer-events-none fixed inset-0 z-50">
        <!-- Botón flotante fijo en esquina inferior derecha -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 scale-90 opacity-0"
            enter-to-class="translate-y-0 scale-100 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 scale-100 opacity-100"
            leave-to-class="translate-y-2 scale-90 opacity-0"
        >
            <button
                v-if="!isOpen"
                type="button"
                aria-label="Abrir asesor IA de WeCar"
                class="pointer-events-auto fixed right-4 flex items-center gap-2.5 rounded-full border border-white/20 px-4 py-3 text-sm font-semibold text-white shadow-elegant transition-all duration-200 hover:-translate-y-0.5 hover:brightness-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary active:scale-95 lg:right-6 lg:bottom-6"
                :class="hasCompareSelection ? 'bottom-40' : 'bottom-20'"
                style="background: var(--gradient-primary); box-shadow: 0 10px 28px color-mix(in srgb, var(--primary) 36%, transparent);"
                @click="open"
            >
                <span class="relative grid h-7 w-7 place-items-center rounded-full bg-white/20">
                    <Sparkles class="h-4 w-4" />
                    <span class="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-primary bg-emerald-400" />
                </span>
                <span class="hidden sm:inline">Asesor IA</span>
            </button>
        </Transition>

        <!-- Panel flotante del chat -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-3 scale-95 opacity-0"
            enter-to-class="translate-y-0 scale-100 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 scale-100 opacity-100"
            leave-to-class="translate-y-3 scale-95 opacity-0"
        >
            <section
                v-if="isOpen"
                role="dialog"
                aria-modal="false"
                aria-label="Asesor IA de WeCar"
                class="pointer-events-auto fixed inset-x-3 flex h-[min(74vh,580px)] flex-col overflow-hidden rounded-3xl border border-border bg-card shadow-elegant sm:left-auto sm:right-4 sm:w-[416px] lg:right-6 lg:bottom-6 lg:h-[min(640px,calc(100vh-3rem))]"
                :class="hasCompareSelection ? 'bottom-40' : 'bottom-20'"
            >
                <!-- Header -->
                <header
                    class="flex shrink-0 items-center justify-between gap-3 px-4 py-3.5 text-white"
                    style="background: var(--gradient-dark);"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="relative grid h-10 w-10 shrink-0 place-items-center rounded-2xl text-white shadow-soft"
                            style="background: var(--gradient-primary);"
                        >
                            <Sparkles class="h-5 w-5" />
                            <span class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full border-2 border-secondary bg-emerald-400" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-bold tracking-tight">WeCar IA</h2>
                            <p class="truncate text-[11px] text-white/75">
                                Autos disponibles y financiamiento
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            v-if="messages.length > 0"
                            type="button"
                            title="Nueva conversación"
                            aria-label="Reiniciar conversación"
                            class="grid h-8 w-8 place-items-center rounded-full text-white/75 transition hover:bg-white/10 hover:text-white"
                            @click="resetConversation"
                        >
                            <RotateCcw class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            title="Cerrar"
                            aria-label="Cerrar asesor IA"
                            class="grid h-8 w-8 place-items-center rounded-full text-white/75 transition hover:bg-white/10 hover:text-white"
                            @click="close"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                </header>

                <!-- Banner contextual si el usuario está viendo un auto -->
                <div
                    v-if="pageContext.car_title"
                    class="flex shrink-0 items-center justify-between gap-2 border-b border-border bg-accent/60 px-4 py-2 text-xs text-accent-foreground"
                >
                    <div class="flex min-w-0 items-center gap-1.5">
                        <CarIcon class="h-3.5 w-3.5 shrink-0 text-primary" />
                        <span class="truncate font-medium">Viendo: {{ pageContext.car_title }}</span>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 font-semibold text-primary hover:underline"
                        @click="handleQuickReply('Cotizar crédito para este auto')"
                    >
                        Cotizar
                    </button>
                </div>

                <!-- Lista de mensajes -->
                <div
                    ref="messagesContainer"
                    aria-live="polite"
                    class="flex-1 space-y-4 overflow-y-auto bg-background/60 px-4 py-4"
                >
                    <!-- Estado de bienvenida -->
                    <div v-if="messages.length === 0" class="space-y-4">
                        <div class="rounded-2xl border border-border bg-card p-4 shadow-soft">
                            <div class="mb-2 inline-flex items-center gap-1.5 rounded-full bg-accent px-2.5 py-1 text-[11px] font-semibold text-accent-foreground">
                                <Sparkles class="h-3 w-3 text-primary" />
                                Asesor automotriz en vivo
                            </div>
                            <p class="text-sm font-semibold text-secondary">
                                ¡Hola! Soy tu asesor inteligente de WeCar.
                            </p>
                            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                Puedo orientarte sobre WeCar, encontrar vehículos reales del catálogo, comparar opciones y ayudarte con financiamiento, certificación o garantía.
                            </p>
                        </div>

                        <div class="space-y-2">
                            <p class="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                Prueba preguntando
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="prompt in initialQuickReplies"
                                    :key="prompt"
                                    type="button"
                                    class="rounded-2xl border border-border bg-card px-3 py-2 text-left text-xs font-medium text-secondary transition hover:border-primary/40 hover:bg-accent/50"
                                    @click="handleQuickReply(prompt)"
                                >
                                    {{ prompt }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Historial de mensajes -->
                    <div
                        v-for="(msg, index) in messages"
                        :key="msg.id"
                        class="flex flex-col gap-2.5"
                        :class="msg.role === 'user' ? 'items-end' : 'items-start'"
                    >
                        <!-- Burbuja de texto -->
                        <div
                            class="max-w-[88%] rounded-2xl px-3.5 py-2.5 text-[13px] leading-relaxed shadow-soft"
                            :class="
                                msg.role === 'user'
                                    ? 'rounded-br-md bg-secondary text-secondary-foreground'
                                    : 'rounded-bl-md border border-border bg-card text-foreground'
                            "
                        >
                            <p
                                v-for="(line, lineIdx) in parseLines(msg.content)"
                                :key="lineIdx"
                                :class="lineIdx > 0 ? 'mt-1.5' : ''"
                            >
                                <template v-for="(seg, segIdx) in line" :key="segIdx">
                                    <strong v-if="seg.bold" class="font-semibold">{{ seg.text }}</strong>
                                    <span v-else>{{ seg.text }}</span>
                                </template>
                            </p>
                        </div>

                        <!-- Tarjetas de autos recomendados -->
                        <div v-if="msg.cars && msg.cars.length > 0" class="w-full space-y-2">
                            <article
                                v-for="car in msg.cars"
                                :key="`${car.kind}-${car.id}`"
                                class="overflow-hidden rounded-2xl border border-border bg-card p-2.5 shadow-soft transition hover:border-primary/40"
                            >
                                <div class="flex gap-2.5">
                                    <div class="relative h-20 w-24 shrink-0 overflow-hidden rounded-xl bg-muted">
                                        <img
                                            v-if="car.image"
                                            :src="car.image"
                                            :alt="car.title"
                                            loading="lazy"
                                            class="h-full w-full object-cover"
                                        />
                                        <div v-else class="grid h-full w-full place-items-center text-muted-foreground">
                                            <CarIcon class="h-6 w-6 opacity-50" />
                                        </div>
                                    </div>

                                    <div class="flex min-w-0 flex-1 flex-col justify-between">
                                        <div>
                                            <h3 class="line-clamp-2 text-xs font-bold leading-snug text-secondary">
                                                {{ car.title }}
                                            </h3>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-muted-foreground">
                                                <span v-if="car.year">{{ car.year }}</span>
                                                <span v-if="car.version">· {{ car.version }}</span>
                                                <span v-if="formatKm(car.km)">· {{ formatKm(car.km) }}</span>
                                                <span v-if="car.body">· {{ car.body }}</span>
                                                <span v-if="car.location" class="inline-flex items-center gap-0.5 truncate">
                                                    <MapPin class="h-3 w-3 shrink-0" />
                                                    {{ car.location }}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="mt-1.5 flex items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <span class="block text-sm font-extrabold text-primary">
                                                    {{ formatCurrency(car.price) }}
                                                </span>
                                                <span class="block truncate text-[10px] text-muted-foreground">
                                                    {{ car.platformName }}
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center gap-1 rounded-lg border border-border bg-muted/60 px-2 py-1 text-[11px] font-semibold text-secondary transition hover:border-primary/40 hover:bg-accent"
                                                    @click="askToFinanceCar(car)"
                                                >
                                                    <Calculator class="h-3 w-3 text-primary" />
                                                    Crédito
                                                </button>
                                                <Link
                                                    :href="car.url"
                                                    class="inline-flex items-center gap-0.5 rounded-lg bg-secondary px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-secondary/90"
                                                >
                                                    Ver
                                                    <ArrowRight class="h-3 w-3" />
                                                </Link>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>

                            <Link
                                v-if="msg.catalogUrl"
                                :href="msg.catalogUrl"
                                class="flex items-center justify-center gap-1.5 rounded-xl border border-primary/30 bg-accent/70 px-3 py-2 text-xs font-semibold text-accent-foreground transition hover:bg-accent"
                            >
                                Ver todos los resultados en el catálogo
                                <ArrowRight class="h-3.5 w-3.5" />
                            </Link>
                        </div>

                        <!-- Enlaces verificados de WeCar -->
                        <div v-if="msg.links && msg.links.length > 0" class="flex flex-wrap gap-1.5">
                            <a
                                v-for="link in msg.links"
                                :key="link.url"
                                :href="link.url"
                                class="inline-flex items-center gap-1 rounded-full border border-primary/30 bg-accent/70 px-3 py-1.5 text-[11px] font-semibold text-accent-foreground transition hover:bg-accent"
                            >
                                {{ link.label }}
                                <ArrowRight class="h-3 w-3" />
                            </a>
                        </div>

                        <!-- Tarjeta de simulación de financiamiento -->
                        <div
                            v-if="msg.financing"
                            class="w-full overflow-hidden rounded-2xl border border-border bg-card shadow-soft"
                        >
                            <div class="flex items-center justify-between gap-2 border-b border-border bg-muted/40 px-3.5 py-2.5">
                                <div class="flex min-w-0 items-center gap-2">
                                    <div class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-primary/15 text-primary">
                                        <Landmark class="h-4 w-4" />
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-bold text-secondary">
                                            {{ msg.financing.vehicleLabel }}
                                        </p>
                                        <p class="text-[10px] text-muted-foreground">
                                            {{ msg.financing.eligibleCount }} de {{ msg.financing.totalFinancieras }} financieras elegibles
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="
                                        msg.financing.isEstimate
                                            ? 'bg-amber-100 text-amber-800'
                                            : 'bg-emerald-100 text-emerald-800'
                                    "
                                >
                                    {{ msg.financing.isEstimate ? 'Estimado' : 'Precalificado' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-3 gap-2 border-b border-border px-3.5 py-3 text-center">
                                <div>
                                    <p class="text-[10px] text-muted-foreground">Mensualidad</p>
                                    <p class="text-sm font-extrabold text-primary">
                                        {{ formatCurrency(msg.financing.estimatedMonthly) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-muted-foreground">
                                        Enganche ({{ msg.financing.downPaymentPct }}%)
                                    </p>
                                    <p class="text-xs font-bold text-secondary">
                                        {{ formatCurrency(msg.financing.downPayment) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[10px] text-muted-foreground">Plazo</p>
                                    <p class="text-xs font-bold text-secondary">
                                        {{ msg.financing.termMonths }} meses
                                    </p>
                                </div>
                            </div>

                            <div v-if="msg.financing.topOffers.length > 0" class="divide-y divide-border/70 px-3.5">
                                <div
                                    v-for="offer in msg.financing.topOffers.slice(0, 3)"
                                    :key="offer.nombre"
                                    class="flex items-center justify-between gap-2 py-2.5 text-xs"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <BadgeCheck
                                                v-if="offer.elegible"
                                                class="h-3.5 w-3.5 shrink-0 text-emerald-600"
                                            />
                                            <span class="truncate font-semibold text-secondary">{{ offer.nombre }}</span>
                                        </div>
                                        <p class="mt-0.5 text-[10px] text-muted-foreground">
                                            Tasa {{ offer.tasa }}% · CAT {{ offer.cat }}% · {{ offer.plazoEfectivo }}m
                                        </p>
                                        <a
                                            v-if="offer.politicasUrl"
                                            :href="offer.politicasUrl"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-0.5 inline-flex items-center gap-1 text-[10px] font-medium text-primary hover:underline"
                                        >
                                            Ver políticas
                                            <ExternalLink class="h-2.5 w-2.5" />
                                        </a>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p class="font-bold text-secondary">{{ formatCurrency(offer.mensualidad) }}/m</p>
                                        <p class="text-[10px] text-muted-foreground">
                                            {{ offer.elegible ? `${offer.probabilidadAprobacion}% prob.` : 'Revisar' }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="border-t border-border bg-muted/30 p-3">
                                <Link
                                    :href="msg.financing.creditUrl"
                                    class="flex w-full items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-white transition hover:brightness-105"
                                    style="background: var(--gradient-primary);"
                                >
                                    Continuar solicitud en Crédito
                                    <ArrowRight class="h-3.5 w-3.5" />
                                </Link>
                            </div>
                        </div>

                        <!-- Sugerencias rápidas en el último mensaje del asistente -->
                        <div
                            v-if="isLatestAssistant(index, msg) && msg.quickReplies && msg.quickReplies.length > 0 && !loading"
                            class="flex flex-wrap gap-1.5 pt-0.5"
                        >
                            <button
                                v-for="chip in msg.quickReplies"
                                :key="chip"
                                type="button"
                                class="rounded-full border border-border bg-card px-2.5 py-1 text-[11px] font-medium text-secondary transition hover:border-primary/40 hover:bg-accent"
                                @click="handleQuickReply(chip)"
                            >
                                {{ chip }}
                            </button>
                        </div>
                    </div>

                    <!-- Indicador de carga -->
                    <div v-if="loading" class="flex items-center gap-2">
                        <div class="inline-flex items-center gap-2 rounded-2xl rounded-bl-md border border-border bg-card px-3.5 py-2.5 text-xs text-muted-foreground shadow-soft">
                            <LoaderCircle class="h-3.5 w-3.5 animate-spin text-primary" />
                            <span>Consultando inventario y financieras…</span>
                        </div>
                    </div>

                    <!-- Mensaje de error -->
                    <div
                        v-if="error"
                        class="rounded-xl border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                    >
                        {{ error }}
                    </div>
                </div>

                <!-- Composer -->
                <form
                    class="shrink-0 border-t border-border bg-card px-3 py-2.5"
                    @submit.prevent="handleSubmit"
                >
                    <div class="flex items-end gap-2 rounded-2xl border border-border bg-background px-3 py-2 focus-within:border-primary/60 focus-within:ring-2 focus-within:ring-primary/15">
                        <textarea
                            ref="inputRef"
                            v-model="draft"
                            rows="1"
                            maxlength="600"
                            aria-label="Mensaje para el asesor IA"
                            placeholder="Ej. ¿Qué servicios ofrece WeCar? o busco SUV hasta $350,000..."
                            class="max-h-24 min-h-6 flex-1 resize-none bg-transparent text-xs leading-relaxed text-foreground placeholder:text-muted-foreground/70 focus:outline-none"
                            :disabled="loading"
                            @keydown="handleKeydown"
                            @input="handleInputResize"
                        />
                        <button
                            type="submit"
                            aria-label="Enviar mensaje"
                            :disabled="loading || draft.trim().length === 0"
                            class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-white transition hover:brightness-105 disabled:cursor-not-allowed disabled:opacity-45"
                            style="background: var(--gradient-primary);"
                        >
                            <LoaderCircle v-if="loading" class="h-4 w-4 animate-spin" />
                            <Send v-else class="h-4 w-4" />
                        </button>
                    </div>
                    <p class="mt-1.5 text-center text-[10px] text-muted-foreground/80">
                        Precios y mensualidades referenciales · Catálogo WeCar
                    </p>
                </form>
            </section>
        </Transition>
    </div>
</template>
