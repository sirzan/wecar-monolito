<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Building2, Check, CreditCard, Crown, Plus, ShieldCheck, Sparkles } from '@lucide/vue';
import PanelLayout from '@/layouts/PanelLayout.vue';
import Button from '@/components/ui/Button.vue';

defineOptions({ layout: PanelLayout });

const page = usePage<{ auth: { user: { name: string } | null } }>();
const userName = computed(() => page.props.auth.user?.name ?? '');

defineProps<{
    stats: { cars: number; active_cars: number; agency_cars: number; leads: number };
    agencies: { id: string; slug: string; name: string; role: string | null; cars: number; plan: string }[];
    recentCars: { id: string; slug: string; title: string; price: number; status?: string | null }[];
    recentLeads: { id: string; contact_name: string | null; contact_phone: string | null; status: string; car: string; created_at: string | null }[];
    plans: { id: string; key_name: string; name: string; price: number; duration: string; max_cars: number; highlight: boolean; features: string[] }[];
}>();

const promos = [
    {
        badge: 'Publicación ágil',
        icon: Sparkles,
        title: '¿Listo para vender tu auto al mejor precio?',
        text: 'Publica en menos de 2 minutos. Consulta el valor referencial de Libro Azul y recibe prospectos precalificados.',
        cta: 'Publicar auto',
        href: '/vende',
        secondary: { label: 'Mis trámites de crédito', href: '/panel/tramites' },
    },
    {
        badge: 'Membresía inteligente',
        icon: Crown,
        title: 'Busca en más plataformas sin límites',
        desc: '',
        text: 'Accede a búsquedas externas ilimitadas, tokens preferenciales y alertas de nuevos anuncios para encontrar tu auto ideal.',
        cta: 'Ver membresía',
        href: '/panel/membresia',
        secondary: { label: 'Comparar planes', href: '/panel/membresia' },
    },
    {
        badge: 'Membresía WeCar',
        icon: ShieldCheck,
        title: 'Financia tu próximo auto con mejores condiciones',
        text: 'Cotiza con más de 50 bancos y financieras desde tu panel y da seguimiento a tu solicitud en un solo lugar.',
        cta: 'Conocer membresía',
        href: '/panel/membresia',
        secondary: { label: 'Mis trámites', href: '/panel/tramites' },
    },
];

const promoIndex = ref(0);
const promoPaused = ref(false);
let promoTimer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    promoTimer = setInterval(() => {
        if (!promoPaused.value) {
            promoIndex.value = (promoIndex.value + 1) % promos.length;
        }
    }, 5000);
});

onBeforeUnmount(() => {
    if (promoTimer) clearInterval(promoTimer);
});

const formatPrice = (value: number) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 }).format(value);
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-black text-secondary sm:text-3xl">Hola, {{ userName }}</h1>
            <p class="mt-1 text-sm text-muted-foreground">Administra tus publicaciones de vehículos, agencias y solicitudes de crédito.</p>
        </div>

        <!-- Carrusel de promociones -->
        <div
            class="relative overflow-hidden rounded-3xl bg-secondary p-6 text-secondary-foreground shadow-lg sm:p-8"
            @mouseenter="promoPaused = true"
            @mouseleave="promoPaused = false"
        >
            <div class="relative z-10 max-w-xl">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-primary/20 px-3 py-1 text-xs font-bold text-primary">
                    <component :is="promos[promoIndex].icon" class="h-3.5 w-3.5" /> {{ promos[promoIndex].badge }}
                </span>
                <h2 class="mt-3 text-xl font-black sm:text-2xl">{{ promos[promoIndex].title }}</h2>
                <p class="mt-2 text-sm text-secondary-foreground/80">
                    {{ promos[promoIndex].text }}
                </p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <Button as="a" :href="promos[promoIndex].href" variant="hero" class="gap-2">
                        <Plus v-if="promoIndex === 0" class="h-4 w-4" />
                        <Crown v-else-if="promoIndex === 1" class="h-4 w-4" />
                        <ShieldCheck v-else class="h-4 w-4" />
                        {{ promos[promoIndex].cta }}
                    </Button>
                    <Button as="a" :href="promos[promoIndex].secondary.href" variant="white" class="gap-2">
                        <CreditCard class="h-4 w-4" /> {{ promos[promoIndex].secondary.label }}
                    </Button>
                </div>

                <div class="mt-5 flex items-center gap-1.5">
                    <button
                        v-for="(_, index) in promos"
                        :key="index"
                        type="button"
                        :aria-label="`Ir a la promoción ${index + 1}`"
                        class="h-1.5 rounded-full transition-all"
                        :class="index === promoIndex ? 'w-6 bg-primary' : 'w-2.5 bg-white/30 hover:bg-white/50'"
                        @click="promoIndex = index"
                    />
                </div>
            </div>
            <div class="pointer-events-none absolute -bottom-10 -right-10 h-64 w-64 rounded-full bg-primary/20 blur-3xl" />
        </div>

        <!-- Métricas numéricas -->
        <div v-if="agencies.length" class="rounded-3xl border border-border/70 bg-card p-5 shadow-soft">
            <div class="flex items-center justify-between">
                <p class="text-xs font-bold text-muted-foreground">Autos de agencia</p>
                <Building2 class="h-4 w-4 text-primary" />
            </div>
            <p class="mt-3 text-3xl font-black text-secondary">{{ stats.agency_cars }}</p>
            <p class="mt-2 text-xs text-muted-foreground">Inventario compartido de red</p>
        </div>

        <!-- Invitación a perfil de agencia para usuarios personales -->
        <div v-if="!agencies.length" class="flex flex-col items-start justify-between gap-4 rounded-3xl border border-dashed border-border bg-card p-6 shadow-soft sm:flex-row sm:items-center">
            <div class="flex items-start gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                    <Building2 class="h-5 w-5" />
                </span>
                <div>
                    <h2 class="text-base font-black text-secondary">¿Eres lote o concesionaria?</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Cambia a un perfil de agencia para administrar inventario, leads y equipo.
                    </p>
                </div>
            </div>
            <Button as="a" href="/panel/configuracion" variant="outline" class="shrink-0">Cambiar a perfil de agencia</Button>
        </div>

        <!-- Secciones de Agencia y Leads -->
        <div v-if="agencies.length" class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-3xl border border-border/70 bg-card p-6 shadow-soft">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-black text-secondary">Mis agencias asociadas</h2>
                    <Link href="/panel/agencia/crear" class="text-xs font-bold text-primary hover:underline">Crear agencia</Link>
                </div>
                <div v-if="agencies.length" class="mt-4 space-y-3">
                    <Link
                        v-for="agency in agencies"
                        :key="agency.id"
                        :href="`/panel/agencia/${agency.slug}/resumen`"
                        class="flex items-center justify-between rounded-2xl border border-border p-4 transition hover:border-primary/50 hover:bg-muted/30"
                    >
                        <div>
                            <p class="font-bold text-secondary">{{ agency.name }}</p>
                            <p class="text-xs text-muted-foreground">{{ agency.cars }} autos publicados · Plan {{ agency.plan }}</p>
                        </div>
                        <span class="rounded-full bg-accent px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-primary">
                            {{ agency.role }}
                        </span>
                    </Link>
                </div>
                <div v-else class="mt-4 rounded-2xl border border-dashed border-border p-6 text-center">
                    <p class="text-xs text-muted-foreground">¿Eres lote o concesionaria? Crea una agencia para inventario colaborativo.</p>
                    <Button as="a" href="/panel/agencia/crear" variant="outline" size="sm" class="mt-3">
                        Crear perfil de agencia
                    </Button>
                </div>
            </section>

            <section class="rounded-3xl border border-border/70 bg-card p-6 shadow-soft">
                <h2 class="text-base font-black text-secondary">Leads de compradores recientes</h2>
                <div v-if="recentLeads.length" class="mt-4 space-y-3">
                    <div v-for="lead in recentLeads" :key="lead.id" class="flex items-center justify-between rounded-2xl border border-border p-3">
                        <div>
                            <p class="text-sm font-bold text-secondary">{{ lead.contact_name ?? 'Comprador interesado' }}</p>
                            <p class="text-xs text-muted-foreground">{{ lead.car }} · {{ lead.contact_phone ?? 'Teléfono privado' }}</p>
                        </div>
                        <span class="rounded-full bg-accent px-2.5 py-0.5 text-[10px] font-bold uppercase text-primary">
                            {{ lead.status }}
                        </span>
                    </div>
                </div>
                <div v-else class="mt-4 rounded-2xl border border-dashed border-border p-6 text-center">
                    <p class="text-xs text-muted-foreground">Aún no tienes mensajes ni solicitudes de contacto.</p>
                </div>
            </section>
        </div>

        <!-- Publicaciones Recientes -->
        <section class="rounded-3xl border border-border/70 bg-card p-6 shadow-soft">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-black text-secondary">Publicaciones recientes</h2>
                <Link href="/panel/publicaciones" class="text-xs font-bold text-primary hover:underline">Ver todas</Link>
            </div>
            <div v-if="recentCars.length" class="mt-4 divide-y divide-border/60">
                <Link
                    v-for="car in recentCars"
                    :key="car.id"
                    :href="`/auto/${car.slug}`"
                    class="flex items-center justify-between py-3 transition hover:text-primary"
                >
                    <div>
                        <p class="font-bold text-secondary">{{ car.title }}</p>
                        <p class="text-xs text-muted-foreground capitalize">{{ car.status ?? 'activo' }}</p>
                    </div>
                    <p class="font-black text-primary">{{ formatPrice(car.price) }}</p>
                </Link>
            </div>
            <div v-else class="mt-4 rounded-2xl border border-dashed border-border p-6 text-center">
                <p class="text-xs text-muted-foreground">Aún no has publicado ningún vehículo.</p>
                <Button as="a" href="/vende" variant="outline" size="sm" class="mt-3">
                    Publicar ahora
                </Button>
            </div>
        </section>

        <!-- Planes de publicación -->
        <section v-if="plans.length" class="rounded-3xl border border-border/70 bg-card p-6 shadow-soft">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-base font-black text-secondary">Planes de publicación</h2>
                    <p class="mt-1 text-xs text-muted-foreground">Elige el plan que mejor se adapte a tu inventario.</p>
                </div>
                <Link href="/panel/facturacion" class="text-xs font-bold text-primary hover:underline">Ver facturación</Link>
            </div>

            <div class="mt-5 grid gap-5 md:grid-cols-3">
                <div
                    v-for="plan in plans"
                    :key="plan.id"
                    class="rounded-3xl border bg-card p-5 shadow-soft"
                    :class="plan.highlight ? 'border-primary' : 'border-border'"
                >
                    <p class="text-xs font-bold uppercase tracking-wide text-primary">{{ plan.name }}</p>
                    <p class="mt-2 text-2xl font-black text-secondary">{{ plan.price === 0 ? 'Gratis' : formatPrice(plan.price) }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">{{ plan.duration }} · hasta {{ plan.max_cars }} {{ plan.max_cars === 1 ? 'auto' : 'autos' }}</p>
                    <ul class="mt-4 space-y-2 text-xs text-muted-foreground">
                        <li v-for="feature in plan.features" :key="feature" class="flex items-start gap-2">
                            <Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" /> {{ feature }}
                        </li>
                    </ul>
                    <Button as="a" href="/vende" class="mt-4 w-full" :variant="plan.highlight ? 'hero' : 'outline'">Elegir plan</Button>
                </div>
            </div>
        </section>
    </div>
</template>
