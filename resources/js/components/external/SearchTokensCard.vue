<script setup lang="ts">
import { computed, ref } from 'vue';
import { ArrowRight, CheckCircle2, Globe, Link2, Sparkles, Zap } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import type { ExternalPlatform, ExternalSearchStatus } from '@/types/external';

const props = defineProps<{
    status: ExternalSearchStatus | null;
    onSearch?: () => void;
}>();

const subscribed = computed(() => props.status?.subscribed ?? false);
const unlimited = computed(() => props.status?.unlimited ?? false);
const isAdmin = computed(() => props.status?.is_admin ?? false);
const balance = computed(() => props.status?.token_balance ?? 0);
const hasCoupon = computed(() => props.status?.has_coupon ?? false);
const hasFullAccess = computed(() => subscribed.value || unlimited.value);
const isPaused = ref(false);
const failedLogos = ref<Record<string, boolean>>({});

const sourceIcons: Record<string, string> = {
    autocosmos: '/images/platforms/autocosmos-icon.png',
    facebook: '/images/platforms/facebook-icon.png',
    google: '/images/platforms/google-icon.png',
    kavak: '/images/platforms/kavak-icon.png',
    mercadolibre: '/images/platforms/mercadolibre-icon.svg',
    seminuevos: '/images/platforms/seminuevos-icon.png',
};

const platforms = computed<ExternalPlatform[]>(() => props.status?.platforms ?? []);
const marqueePlatforms = computed(() =>
    platforms.value.map((platform) => ({
        ...platform,
        icon: sourceIcons[platform.id] ?? `/images/platforms/${platform.id}.svg`,
    })),
);
</script>

<template>
    <div class="overflow-hidden rounded-3xl border border-border bg-card shadow-soft">
        <div class="relative overflow-hidden bg-secondary px-4 py-1.5 text-white sm:px-6 sm:py-2.5">
            <div class="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-primary/20 blur-2xl" />
            <div class="relative flex items-center gap-3">
                <div class="grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-gradient-primary text-primary-foreground shadow-soft sm:h-9 sm:w-9">
                    <Globe class="h-4 w-4" />
                </div>
                <h3 class="relative text-sm font-black leading-tight text-white sm:text-lg">Si no lo ves aquí, lo buscamos por ti.</h3>
            </div>
        </div>

        <div v-if="hasFullAccess" class="flex flex-col items-center justify-center gap-3 px-5 py-6 text-center sm:py-7">
            <CheckCircle2 class="h-9 w-9 text-emerald-500" />
            <div>
                <p class="text-base font-black text-secondary sm:text-lg">
                    {{ isAdmin ? 'Acceso administrador activo' : 'Ya cuentas con membresía activa' }}
                </p>
                <p class="mt-1 text-xs text-muted-foreground sm:text-sm">Búsquedas, vistas y anuncios externos sin límite.</p>
            </div>
            <Button variant="hero" class="mt-1 h-10 gap-2 rounded-full px-6 text-sm font-black" @click="onSearch?.()">
                <Sparkles class="h-4 w-4" /> Buscar ahora <ArrowRight class="h-4 w-4" />
            </Button>
        </div>

        <div v-else class="grid gap-0 lg:grid-cols-[1.1fr_1px_1fr]">
            <div class="flex min-w-0 flex-col justify-center border-b border-border px-4 py-1 sm:px-6 lg:border-b-0 lg:py-1.5">
                <div
                    v-if="marqueePlatforms.length"
                    class="platforms-viewport relative -mx-2 min-w-0 overflow-hidden"
                    aria-label="Plataformas de búsqueda externas"
                    @mouseenter="isPaused = true"
                    @mouseleave="isPaused = false"
                >
                    <div class="platforms-track" :style="{ animationPlayState: isPaused ? 'paused' : 'running' }">
                        <div
                            v-for="groupIndex in 4"
                            :key="groupIndex"
                            class="platforms-group"
                            :aria-hidden="groupIndex > 1 ? 'true' : undefined"
                        >
                            <div
                                v-for="platform in marqueePlatforms"
                                :key="`${groupIndex}-${platform.id}`"
                                class="platform-slot"
                            >
                                <span class="grid h-10 w-10 place-items-center rounded-full border border-border bg-white shadow-soft sm:h-14 sm:w-14">
                                    <img
                                        v-if="!failedLogos[`${groupIndex}-${platform.id}`]"
                                        :src="platform.icon"
                                        :alt="platform.name"
                                        class="h-[90%] w-[90%] rounded-[22%] object-contain"
                                        loading="lazy"
                                        decoding="async"
                                        @error="failedLogos[`${groupIndex}-${platform.id}`] = true"
                                    />
                                    <span v-else class="text-[10px] font-black leading-none text-secondary">{{ platform.name }}</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                <p v-else class="px-2 text-center text-xs font-semibold text-muted-foreground">
                    Las fuentes disponibles se muestran al iniciar la búsqueda.
                </p>
            </div>

            <div class="hidden bg-border lg:block" />

            <div class="flex min-w-0 flex-col justify-center px-4 py-1 sm:px-6 sm:py-1.5">
                <div class="rounded-2xl bg-primary/5 p-1 sm:p-1.5">
                    <div class="flex items-start gap-2">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary">
                            <Zap class="h-3.5 w-3.5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold leading-tight text-secondary sm:text-sm">
                                Amplía tu búsqueda cuando lo necesites.
                            </p>
                            <p class="mt-0.5 text-[10px] leading-snug text-muted-foreground sm:text-xs">
                                Compra tokens desde
                                <strong class="font-bold text-primary">$49</strong> o actívate con una membresía desde
                                <strong class="font-bold text-primary">$499</strong> al mes.
                            </p>
                            <p v-if="hasCoupon" class="mt-1 text-[11px] font-bold text-primary sm:text-xs">
                                Cupón TKNS50: 50% en tokens.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mt-0.5 flex flex-wrap items-center justify-between gap-1.5 sm:mt-1">
                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold text-secondary">
                        <span class="rounded-full bg-muted px-2.5 py-0.5">Tokens: {{ balance }}</span>
                        <span class="rounded-full bg-muted px-2.5 py-0.5">{{ subscribed ? 'Membresía activa' : 'Sin membresía' }}</span>
                    </div>

                    <Link
                        href="/panel/membresia"
                        class="inline-flex h-7 shrink-0 items-center justify-center gap-1 rounded-full border border-primary/30 bg-accent/50 px-2.5 text-[10px] font-black text-primary transition hover:bg-accent sm:h-9 sm:gap-1.5 sm:px-4 sm:text-xs"
                    >
                        <Link2 class="h-3 w-3 sm:h-3.5 sm:w-3.5" />
                        {{ subscribed ? 'Ver membresía' : 'Suscríbete' }}
                        <ArrowRight class="h-3 w-3 sm:h-3.5 sm:w-3.5" />
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.platforms-viewport {
    --platform-gap: 1.5rem;
}

.platforms-track {
    display: flex;
    width: max-content;
    animation: platforms-marquee 16.4s linear infinite;
    will-change: transform;
}

.platforms-group {
    display: flex;
}

.platform-slot {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    padding: 0 calc(var(--platform-gap) / 2);
}

.platforms-viewport:hover .platforms-track {
    animation-play-state: paused;
}

@keyframes platforms-marquee {
    from {
        transform: translate3d(0, 0, 0);
    }

    to {
        transform: translate3d(-50%, 0, 0);
    }
}

@media (min-width: 640px) {
    .platforms-viewport {
        --platform-gap: 3.75rem;
    }

    .platforms-track {
        animation-duration: 26.4s;
    }
}

@media (prefers-reduced-motion: reduce) {
    .platforms-viewport {
        overflow-x: auto;
    }

    .platforms-track {
        animation: none;
    }
}
</style>
