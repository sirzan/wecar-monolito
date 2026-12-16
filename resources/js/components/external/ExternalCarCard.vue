<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ExternalLink, GitCompare, Heart, Landmark, MapPin, Share2 } from '@lucide/vue';
import Button from '@/components/ui/Button.vue';
import CarPhotoStrip from '@/components/site/CarPhotoStrip.vue';
import FinanciarAutoDialog from '@/components/credito/FinanciarAutoDialog.vue';
import { useCompareStore } from '@/stores/compare';
import { useFavoritesStore } from '@/stores/favorites';
import { formatMxn } from '@/lib/currency';
import { estimatedMonthlyFromPrice } from '@/lib/creditCalculator';
import { cn } from '@/lib/utils';
import { toast } from 'vue-sonner';
import type { ExternalCar } from '@/types/external';

const props = defineProps<{ car: ExternalCar; index?: number }>();
const emit = defineEmits<{ open: [car: ExternalCar] }>();

const compare = useCompareStore();
const favorites = useFavoritesStore();
const financeOpen = ref(false);
const isFavorite = computed(() => favorites.hasExternal(props.car.id));

onMounted(() => void favorites.bootstrap());

const slides = computed(() => {
    const images = [props.car.imageUrl, ...(props.car.gallery ?? [])]
        .filter((image): image is string => Boolean(image));

    return images.length ? Array.from(new Set(images)) : ['/placeholder.svg'];
});

const compared = computed(() => compare.has(props.car.id));
const detailUrl = computed(() => props.car.url || `/auto-externo/${props.car.slug || props.car.id}`);
const adUrl = computed(() => props.car.sourceUrl || detailUrl.value);
const approxMonthly = (price: number) => estimatedMonthlyFromPrice(price);

const financeCar = computed(() => ({
    id: props.car.id,
    title: props.car.title,
    brand: props.car.title.split(' ')[0] ?? null,
    model: props.car.title.split(' ').slice(1, 3).join(' ') || null,
    year: props.car.year,
    price: props.car.price,
    km: props.car.km,
}));

const formatKm = (value: number | null) =>
    value == null ? 'Kilometraje no especificado' : `${value.toLocaleString('es-MX')} km`;

const share = async () => {
    const url = new URL(detailUrl.value, window.location.origin).toString();

    if (navigator.share) {
        try {
            await navigator.share({ title: props.car.title, url });
            return;
        } catch {
            // Usuario canceló.
        }
    }

    try {
        await navigator.clipboard.writeText(url);
        toast.success('Enlace del anuncio copiado.');
    } catch {
        toast.error('No pudimos copiar el enlace.');
    }
};

const toggleCompare = () => {
    const wasCompared = compare.has(props.car.id);

    compare.toggle({
        id: props.car.id,
        title: props.car.title,
        image: props.car.imageUrl,
        brand: props.car.title.split(' ')[0] ?? null,
        model: props.car.title.split(' ').slice(1, 3).join(' ') || null,
    });

    if (!wasCompared && window.location.pathname !== '/comprar' && window.location.pathname !== '/comparar') {
        router.visit('/comprar?external=1');
    }
};

const openDetail = (event: MouseEvent) => {
    const target = event.target as HTMLElement | null;

    if (target?.closest('button, a, input, select, textarea, label')) {
        return;
    }

    emit('open', props.car);
};
</script>

<template>
    <div class="group relative flex h-full cursor-pointer flex-row overflow-hidden rounded-3xl border border-primary/30 bg-card shadow-soft transition-all duration-300 hover:-translate-y-1.5 hover:border-primary/60 hover:shadow-elegant sm:flex-col" @click="openDetail">
        <CarPhotoStrip
            :slides="slides"
            :alt="car.title"
            class="aspect-square w-[36%] shrink-0 sm:aspect-[4/3] sm:w-full"
            @open="emit('open', car)"
        >
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-secondary/30 via-transparent to-transparent opacity-0 transition-opacity group-hover:opacity-100" />
        </CarPhotoStrip>

        <div class="flex min-w-0 flex-1 flex-col gap-1 p-2.5 sm:gap-2 sm:p-5">
            <div class="flex items-start justify-between gap-2">
                <button type="button" class="min-w-0 text-left" @click="emit('open', car)">
                    <h3 class="line-clamp-2 text-xs font-extrabold leading-snug text-secondary transition-colors group-hover:text-primary sm:text-sm">
                        {{ car.title }}
                    </h3>
                </button>
                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        :aria-label="isFavorite ? 'Quitar de favoritos' : 'Agregar a favoritos'"
                        class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-accent/60 text-muted-foreground transition-all hover:scale-110 hover:text-primary sm:h-8 sm:w-8"
                        :class="isFavorite ? 'text-primary' : ''"
                        @click="favorites.toggleExternal(car.id)"
                    >
                        <Heart class="h-3.5 w-3.5 sm:h-4 sm:w-4" :class="isFavorite ? 'fill-current' : ''" />
                    </button>
                    <button
                        type="button"
                        aria-label="Compartir anuncio externo"
                        class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-accent/60 text-muted-foreground transition-all hover:scale-110 hover:text-primary sm:h-8 sm:w-8"
                        @click="share"
                    >
                        <Share2 class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                    </button>
                </div>
            </div>

            <p class="text-[11px] text-muted-foreground sm:text-sm">
                {{ car.year ?? 'Año no especificado' }} · {{ formatKm(car.km) }}
            </p>

            <div class="mt-1 sm:mt-3">
                <p class="text-[10px] text-muted-foreground sm:text-[11px]">Precio estimado</p>
                <p class="text-sm font-black text-primary sm:text-xl">{{ car.price == null ? 'Consultar precio' : formatMxn(car.price) }}</p>
                <p v-if="car.price != null" class="mt-0.5 text-[9px] font-semibold text-muted-foreground sm:text-[11px]">
                    Crédito desde <span class="font-bold text-secondary">{{ formatMxn(approxMonthly(car.price)) }}</span>/mes
                </p>
                <p v-if="car.location" class="mt-1 flex items-center gap-1 text-[10px] text-muted-foreground sm:text-xs">
                    <MapPin class="h-3 w-3 shrink-0 sm:h-3.5 sm:w-3.5" /> {{ car.location }}
                </p>
            </div>

            <div class="mt-auto flex w-full flex-col gap-1.5 pt-1.5 sm:pt-3">
                <button
                    type="button"
                    class="inline-flex h-8 w-full items-center justify-center gap-1.5 rounded-full border px-3 text-[11px] font-bold transition-all sm:h-9 sm:text-xs"
                    :class="cn(
                        compared
                            ? 'border-primary bg-primary text-primary-foreground hover:bg-primary/90'
                            : 'border-primary/40 text-primary hover:bg-primary hover:text-primary-foreground',
                    )"
                    @click="toggleCompare"
                >
                    <GitCompare class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                    {{ compared ? 'Quitar del comparador' : 'Comparar auto' }}
                </button>
                <Button
                    as="a"
                    :href="adUrl"
                    :target="car.sourceUrl ? '_blank' : undefined"
                    :rel="car.sourceUrl ? 'noopener noreferrer' : undefined"
                    variant="outline"
                    class="h-8 w-full gap-1.5 rounded-full border-border px-3 text-[11px] font-bold text-secondary sm:h-9 sm:text-xs"
                    title="Ver anuncio"
                    aria-label="Ver anuncio"
                >
                    <ExternalLink class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                    Ver anuncio
                </Button>
                <Button variant="secondary" class="h-8 w-full gap-1.5 rounded-full px-3 text-[11px] font-bold sm:h-9 sm:text-xs" title="Solicitar financiamiento" aria-label="Solicitar financiamiento" @click="financeOpen = true">
                    <Landmark class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                    Solicitar financiamiento
                </Button>
            </div>
        </div>

        <FinanciarAutoDialog :open="financeOpen" :car="financeCar" @close="financeOpen = false" />
    </div>
</template>
