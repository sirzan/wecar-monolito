<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Scale, X } from '@lucide/vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import Button from '@/components/ui/Button.vue';
import { useCompareStore } from '@/stores/compare';

defineOptions({ layout: PublicLayout });

interface CompareCar {
    id: string;
    slug: string;
    title: string;
    year: number;
    km: number;
    price: number;
    image: string | null;
    transmission: string | null;
    fuel: string | null;
    body: string | null;
    color: string | null;
    city: string | null;
    url: string;
    agency: { name: string } | null;
    owner_name: string | null;
}

const props = defineProps<{
    cars: CompareCar[];
    seo: { title: string; description: string; canonical: string };
}>();

const compare = useCompareStore();

const formatPrice = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(value);

const remove = (id: string) => {
    compare.remove(id);
    const remaining = compare.ids;
    router.get('/comparar', remaining.length ? { ids: remaining.join(',') } : {}, { preserveState: true, replace: true });
};

const clear = () => {
    compare.clear();
    router.get('/comparar', {}, { preserveState: true, replace: true });
};

const rows = [
    { label: 'Precio', key: 'price' },
    { label: 'Año', key: 'year' },
    { label: 'Kilometraje', key: 'km' },
    { label: 'Transmisión', key: 'transmission' },
    { label: 'Combustible', key: 'fuel' },
    { label: 'Carrocería', key: 'body' },
    { label: 'Color', key: 'color' },
    { label: 'Ciudad', key: 'city' },
] as const;

const valueFor = (car: CompareCar, key: (typeof rows)[number]['key']) => {
    if (key === 'price') return formatPrice(car.price);
    if (key === 'km') return `${car.km.toLocaleString('es-MX')} km`;
    return (car[key] as string | number | null) ?? '—';
};
</script>

<template>
    <SeoHead :title="seo.title" :description="seo.description" :canonical="seo.canonical" />

    <section class="bg-gradient-hero px-4 py-6 sm:px-6">
        <div class="mx-auto max-w-7xl">
            <h1 class="text-2xl font-black text-secondary sm:text-3xl">Comparar autos</h1>
            <p class="mt-1.5 text-sm text-muted-foreground">Hasta 3 autos lado a lado.</p>
            <Link
                href="/comprar"
                class="mt-4 inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-4 py-2 text-xs font-bold text-secondary transition hover:border-primary/40 hover:text-primary"
            >
                <ArrowLeft class="h-3.5 w-3.5" /> Regresar
            </Link>
        </div>
    </section>

    <section v-if="!cars.length" class="mx-auto grid max-w-4xl place-items-center px-4 py-20 text-center sm:px-6">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-accent text-accent-foreground">
            <Scale class="h-6 w-6" />
        </span>
        <h2 class="mt-6 text-xl font-black text-secondary">No hay autos para comparar</h2>
        <p class="mt-2 text-sm text-muted-foreground">Agrega autos desde el catálogo con el botón “Comparar”.</p>
        <Button as="a" href="/comprar" class="mt-6 rounded-full">Explorar catálogo</Button>
    </section>

    <section v-else class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
        <div class="flex justify-end">
            <Button variant="ghost" size="sm" @click="clear">Limpiar comparador</Button>
        </div>

        <div class="mt-4 overflow-hidden rounded-3xl border border-border bg-card shadow-soft sm:overflow-x-auto">
            <table class="w-full table-fixed border-collapse text-[10px] sm:min-w-[640px] sm:table-auto sm:text-sm">
                <thead>
                    <tr>
                        <th class="hidden w-40 border-b border-border p-4 text-left text-xs uppercase tracking-wide text-muted-foreground sm:table-cell">Auto</th>
                        <th v-for="car in cars" :key="car.id" class="min-w-0 border-b border-l border-border p-1.5 align-top sm:min-w-56 sm:p-4">
                            <div class="relative">
                                <button class="absolute right-0 top-0 grid h-5 w-5 place-items-center rounded-full bg-background/80 text-muted-foreground hover:bg-accent hover:text-destructive sm:h-7 sm:w-7" aria-label="Quitar" @click="remove(car.id)">
                                    <X class="h-3 w-3 sm:h-4 sm:w-4" />
                                </button>
                                <Link :href="car.url">
                                    <img v-if="car.image" :src="car.image" :alt="car.title" class="h-20 w-full rounded-lg object-cover sm:h-32 sm:rounded-xl" />
                                    <div v-else class="grid h-20 place-items-center rounded-lg bg-muted text-muted-foreground sm:h-32 sm:rounded-xl">Sin imagen</div>
                                    <p class="mt-1.5 line-clamp-2 text-left text-[10px] font-bold leading-tight text-secondary sm:mt-3 sm:text-base">{{ car.title }}</p>
                                </Link>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.key" class="odd:bg-muted/30">
                        <th class="hidden p-4 text-left text-xs font-semibold uppercase tracking-wide text-muted-foreground sm:table-cell">{{ row.label }}</th>
                        <td v-for="car in cars" :key="car.id" class="border-l border-border p-1.5 text-[10px] font-semibold text-secondary sm:p-4 sm:text-sm">
                            <span class="mb-0.5 block text-[8px] font-bold uppercase tracking-wide text-muted-foreground sm:hidden">{{ row.label }}</span>
                            {{ valueFor(car, row.key) }}
                        </td>
                    </tr>
                    <tr class="odd:bg-muted/30">
                        <th class="hidden p-4 text-left text-xs font-semibold uppercase tracking-wide text-muted-foreground sm:table-cell">Vendedor</th>
                        <td v-for="car in cars" :key="car.id" class="border-l border-border p-1.5 text-[10px] text-muted-foreground sm:p-4 sm:text-sm">
                            <span class="mb-0.5 block text-[8px] font-bold uppercase tracking-wide text-muted-foreground sm:hidden">Vendedor</span>
                            {{ car.agency?.name ?? car.owner_name ?? 'Wecar' }}
                        </td>
                    </tr>
                    <tr>
                        <th class="hidden p-4 sm:table-cell" />
                        <td v-for="car in cars" :key="car.id" class="border-l border-border p-1.5 sm:p-4">
                            <Button as="a" :href="car.url" class="h-7 w-full rounded-full px-1 text-[9px] sm:h-9 sm:px-4 sm:text-xs">Ver auto</Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
